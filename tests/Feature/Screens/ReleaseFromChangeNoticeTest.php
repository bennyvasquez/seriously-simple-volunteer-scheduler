<?php

namespace Tests\Feature\Screens;

use App\Actions\Accounts\GrantRole;
use App\Actions\Scheduling\AddRegular;
use App\Actions\Scheduling\ConfirmChangeNotice;
use App\Actions\Scheduling\CreateOneTimeShift;
use App\Actions\Scheduling\GenerateShifts;
use App\Actions\Scheduling\UpdateWeeklySlot;
use App\Enums\AssignmentType;
use App\Enums\Role;
use App\Models\Area;
use App\Models\Assignment;
use App\Models\ChangeNotice;
use App\Models\Organization;
use App\Models\Shift;
use App\Models\User;
use App\Models\WeeklySlot;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithTwoFactor;
use Tests\TestCase;

/**
 * "I can't make the new time" carries the change notice, so the release page can fill in the changed dates (#31).
 */
class ReleaseFromChangeNoticeTest extends TestCase
{
    use InteractsWithTwoFactor, RefreshDatabase;

    private const TIMEZONE = 'America/Detroit';

    private const LINE = 'The time changed for your Thursdays from October 15 to November 5. If you can\'t make any of them, pick Several dates. The dates are already filled in. Several dates takes you off every shift between them, and the next step lists them all.';

    private Area $frontDesk;

    private User $coordinator;

    private User $sam;

    private WeeklySlot $slot;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->withoutDefer();
        // Wednesday, October 14, 2026, 9am in Detroit.
        $this->travelTo(CarbonImmutable::parse('2026-10-14 09:00', self::TIMEZONE));
        Organization::factory()->create(['timezone' => self::TIMEZONE, 'weeks_ahead' => 8]);
        $this->frontDesk = Area::factory()->create(['name' => 'Front desk']);
        $this->coordinator = User::factory()->create(['name' => 'Coordinator Example']);
        app(GrantRole::class)->handle(null, $this->coordinator, Role::Coordinator, null);
        $this->enableTwoFactor($this->coordinator);
        $this->sam = User::factory()->cleared()->create(['name' => 'Sam Example', 'email' => 'sam@example.org']);
        // Thursdays, 6:30 to 9:30pm.
        $this->slot = WeeklySlot::factory()->create(['area_id' => $this->frontDesk->id, 'weekday' => 4, 'start_time' => '18:30', 'end_time' => '21:30', 'people_needed' => 2]);
        app(GenerateShifts::class)->handle(Organization::current());
    }

    /** Sam is the regular on the Thursdays from $from to $to, and then the slot moves to 5 to 8pm. Returns Sam's batch. */
    private function moveWithSamOn(string $from, string $to): string
    {
        app(AddRegular::class)->handle(null, $this->slot, $this->sam, $from, $to);
        $slot = $this->slot->fresh();
        app(UpdateWeeklySlot::class)->handle($this->coordinator, $slot, [
            'weekday' => 4, 'start_time' => '17:00', 'end_time' => '20:00',
            'people_needed' => 2, 'shadow_spots' => 0, 'frequency' => $slot->frequency->value,
            'valid_from' => $slot->valid_from->toDateString(), 'valid_until' => $slot->valid_until?->toDateString(),
            'title' => null, 'is_rotation' => false,
        ]);

        return ChangeNotice::query()->where('user_id', $this->sam->id)->value('batch');
    }

    private function thursday(string $date): Shift
    {
        return Shift::query()->where('weekly_slot_id', $this->slot->id)->whereDate('local_date', $date)->firstOrFail();
    }

    private function releasePage(Shift $shift, ?string $notice): TestResponse
    {
        return $this->actingAs($this->sam)->get(route('shifts.release', [$shift] + ($notice === null ? [] : ['notice' => $notice])))->assertOk();
    }

    private function assertTodaysPage(TestResponse $response, string $date): void
    {
        $response->assertDontSee('The time changed for', false)
            ->assertSee('name="from" id="from" value="'.$date.'"', false)
            ->assertSee('name="to" id="to" value="'.$date.'"', false);
    }

    public function test_the_link_from_a_change_carries_the_notice(): void
    {
        $batch = $this->moveWithSamOn('2026-10-15', '2026-11-05');
        $expected = e(route('shifts.release', [$this->thursday('2026-10-15'), 'notice' => $batch]));

        $this->actingAs($this->sam)->get(route('home'))->assertOk()->assertSee($expected, false);
        $this->actingAs($this->sam)->get(route('calendar.shift', $this->thursday('2026-10-15')))->assertOk()->assertSee($expected, false);
        $this->actingAs($this->sam)->get(route('changes.show', $batch))->assertOk()->assertSee($expected, false);
    }

    public function test_the_release_page_fills_in_the_last_changed_date_and_says_which_changed(): void
    {
        $batch = $this->moveWithSamOn('2026-10-15', '2026-11-05');

        $html = $this->releasePage($this->thursday('2026-10-15'), $batch)
            ->assertSee(self::LINE, false)
            ->assertSee('name="from" id="from" value="2026-10-15"', false)
            ->assertSee('name="to" id="to" value="2026-11-05"', false)
            ->assertSee('<input type="hidden" name="notice" value="'.$batch.'">', false)
            ->getContent();

        $this->assertStringNotContainsString('checked', $html);
    }

    public function test_one_changed_shift_leaves_the_page_as_it_was(): void
    {
        $batch = $this->moveWithSamOn('2026-10-15', '2026-10-15');

        $this->assertTodaysPage($this->releasePage($this->thursday('2026-10-15'), $batch), '2026-10-15');
    }

    public function test_someone_elses_or_an_answered_notice_changes_nothing(): void
    {
        $robin = User::factory()->create(['name' => 'Robin Example']);
        $robinsBatch = (string) Str::ulid();
        foreach (['2026-10-15', '2026-10-22'] as $date) {
            $shift = $this->thursday($date);
            Assignment::create(['shift_id' => $shift->id, 'user_id' => $robin->id, 'type' => AssignmentType::Regular]);
            ChangeNotice::create(['batch' => $robinsBatch, 'user_id' => $robin->id, 'shift_id' => $shift->id, 'changed_by' => null, 'was_starts_at' => $shift->starts_at->subHour(), 'was_ends_at' => $shift->ends_at]);
        }
        $batch = $this->moveWithSamOn('2026-10-15', '2026-11-05');
        $shift = $this->thursday('2026-10-15');

        $this->assertTodaysPage($this->releasePage($shift, $robinsBatch), '2026-10-15');
        $this->assertTodaysPage($this->releasePage($shift, 'nonsense'), '2026-10-15');

        app(ConfirmChangeNotice::class)->handle($this->sam, $batch);
        $this->assertTodaysPage($this->releasePage($shift, $batch), '2026-10-15');
    }

    public function test_the_check_step_lists_an_unchanged_shift_inside_the_range(): void
    {
        $monday = app(CreateOneTimeShift::class)->handle($this->coordinator, $this->frontDesk, '2026-10-19', '10:00', '12:00', 1, 0, null);
        Assignment::create(['shift_id' => $monday->id, 'user_id' => $this->sam->id, 'type' => AssignmentType::Regular]);
        $batch = $this->moveWithSamOn('2026-10-15', '2026-11-05');

        $this->actingAs($this->sam)->post(route('shifts.release', $this->thursday('2026-10-15')), ['scope' => 'range', 'from' => '2026-10-15', 'to' => '2026-11-05', 'notice' => $batch])
            ->assertOk()->assertSeeText('Monday, October 19')->assertSeeText('Thursday, November 5');
    }

    public function test_an_error_keeps_the_changed_dates_line(): void
    {
        $batch = $this->moveWithSamOn('2026-10-15', '2026-11-05');
        $shift = $this->thursday('2026-10-15');

        $this->actingAs($this->sam)->post(route('shifts.release', $shift), ['scope' => 'range', 'from' => '2026-10-15', 'to' => '', 'notice' => $batch])
            ->assertRedirect(route('shifts.release', [$shift, 'notice' => $batch]));

        $this->actingAs($this->sam)->get(route('shifts.release', [$shift, 'notice' => $batch]))->assertOk()->assertSee(self::LINE, false);
    }
}
