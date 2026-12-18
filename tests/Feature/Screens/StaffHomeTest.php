<?php

namespace Tests\Feature\Screens;

use App\Actions\Accounts\GrantRole;
use App\Actions\Scheduling\CreateOneTimeShift;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithTwoFactor;
use Tests\TestCase;

/** Home for coordinators and admins (wireframes 65 and 66): what needs attention, their own shifts, then links to manage the organization. VolunteerScreensTest covers everyone else's Home. */
class StaffHomeTest extends TestCase
{
    use InteractsWithTwoFactor, RefreshDatabase;

    private const TIMEZONE = 'America/Detroit';

    private Area $frontDesk;

    private User $coordinator;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutDefer();

        // Wednesday, October 14, 2026, 9am in Detroit.
        $this->travelTo(CarbonImmutable::parse('2026-10-14 09:00', self::TIMEZONE));
        Organization::factory()->create(['name' => 'Example Makerspace', 'timezone' => self::TIMEZONE, 'weeks_ahead' => 8, 'required_shadow_shifts' => 1]);
        $this->frontDesk = Area::factory()->create(['name' => 'Front desk']);
        $this->coordinator = $this->withRole('Chris Coordinator', Role::Coordinator);
        $this->admin = $this->withRole('Ari Admin', Role::Admin);
    }

    private function withRole(string $name, Role $role, ?Area $area = null): User
    {
        $user = User::factory()->create(['name' => $name]);
        app(GrantRole::class)->handle(null, $user, $role, $area);
        $this->enableTwoFactor($user);

        return $user;
    }

    private function shift(string $date, string $from = '18:30', string $to = '21:30', ?Area $area = null): Shift
    {
        return app(CreateOneTimeShift::class)->handle($this->coordinator, $area ?? $this->frontDesk, $date, $from, $to, 1, 1, null);
    }

    private function on(Shift $shift, User $person, AssignmentType $type = AssignmentType::Regular): void
    {
        Assignment::create(['shift_id' => $shift->id, 'user_id' => $person->id, 'type' => $type]);
    }

    private function home(User $user): TestResponse
    {
        return $this->actingAs($user)->get(route('home'))->assertOk();
    }

    public function test_staff_see_attention_then_their_shifts_then_manage(): void
    {
        $this->shift('2026-10-16');

        foreach ([$this->coordinator, $this->admin] as $user) {
            $own = $this->shift('2026-10-17', '13:00', '17:00');
            $this->on($own, $user);

            $this->home($user)
                ->assertSeeTextInOrder(['Hi '.$user->firstName(), 'Needs attention', 'Open shifts', 'Fri Oct 16, 6:30 to 9:30pm', 'Front desk, 1 open', 'Your next shifts', 'Saturday, October 17', 'All my shifts', 'Manage', 'People', 'Areas', 'Organization settings', 'Emails we send', 'Change log', 'Your account', 'Emails you get', 'Sign-in and security', 'Sign out'])
                ->assertSee('href="'.url('/shifts/'.$own->id.'/release').'"', false)
                ->assertDontSee('Open shifts you can claim');
        }
    }

    public function test_an_attention_item_links_to_its_shift_and_marks_the_urgent_ones(): void
    {
        $today = $this->shift('2026-10-14');
        $later = $this->shift('2026-10-20');

        $this->home($this->coordinator)
            ->assertSee('<a href="'.route('calendar.shift', $today).'" class="need urgent">', false)
            ->assertSee('<a href="'.route('calendar.shift', $later).'" class="need">', false)
            ->assertSeeTextInOrder(['Today, 6:30 to 9:30pm', 'Front desk, 1 open, starts today']);
    }

    public function test_every_manage_link_opens(): void
    {
        foreach ([$this->coordinator, $this->admin] as $user) {
            $html = $this->home($user)->getContent();

            foreach (['people.index', 'calendar.areas.index', 'settings', 'emails.index', 'change-log.index'] as $route) {
                $this->assertStringContainsString('<li><a href="'.route($route).'">', $html, $route);
                $this->get(route($route))->assertOk();
            }
        }
    }

    public function test_attention_covers_every_area(): void
    {
        $this->shift('2026-10-16');
        $this->shift('2026-10-17', area: Area::factory()->create(['name' => 'Woodshop']));

        $this->home($this->admin)->assertSeeText('Front desk, 1 open')->assertSeeText('Woodshop, 1 open');
    }

    public function test_long_lists_are_cut_short(): void
    {
        for ($day = 15; $day <= 20; $day++) {
            $this->shift('2026-10-'.$day);
        }

        $response = $this->home($this->coordinator);
        $response->assertSee('<a href="'.route('calendar.week').'">2 more on the Schedule</a>', false)
            ->assertSeeText('Sun Oct 18, 6:30 to 9:30pm')->assertDontSeeText('Mon Oct 19');
        $this->assertSame(4, substr_count($response->getContent(), 'class="need'));
    }

    public function test_people_ready_for_review_and_slots_with_no_regular_have_their_own_groups(): void
    {
        $jamie = User::factory()->create(['name' => 'Jamie Example', 'cleared_at' => null]);
        $done = Shift::create(['area_id' => $this->frontDesk->id, 'local_date' => '2026-10-13', 'starts_at' => '2026-10-13 18:00:00', 'ends_at' => '2026-10-13 20:00:00', 'people_needed' => 1, 'shadow_spots' => 1]);
        $this->on($done, $jamie, AssignmentType::Shadow);
        WeeklySlot::factory()->create(['area_id' => $this->frontDesk->id, 'weekday' => 4, 'start_time' => '18:30', 'end_time' => '21:30']);

        $this->home($this->coordinator)
            ->assertSeeTextInOrder(['Needs attention', 'Ready for review', 'Jamie E.', 'Weekly slots with no regular', 'Front desk', 'Thursdays, 6:30 to 9:30pm', 'Your next shifts'])
            ->assertSee('<a href="'.route('people.show', $jamie).'" class="need">', false);
    }

    public function test_empty_groups_are_left_out(): void
    {
        $this->shift('2026-10-16');

        $this->home($this->coordinator)->assertSeeTextInOrder(['Needs attention', 'Open shifts'])->assertDontSeeText('Ready for review')->assertDontSeeText('Weekly slots with no regular');
    }

    public function test_nothing_to_do_says_so(): void
    {
        $this->home($this->coordinator)->assertSeeText('Nothing needs attention for the next 14 days.')->assertDontSee('Open shifts')
            ->assertSeeText("You're not on any shifts in the next two weeks.");
    }

    public function test_home_opens_with_no_organization(): void
    {
        Organization::query()->delete();

        $this->home($this->admin)->assertSee('Manage')->assertDontSee('Needs attention');
    }

    public function test_a_changed_time_is_asked_about_with_your_shifts(): void
    {
        $shift = $this->shift('2026-10-17');
        $this->on($shift, $this->coordinator);
        ChangeNotice::create(['batch' => (string) Str::ulid(), 'user_id' => $this->coordinator->id, 'shift_id' => $shift->id, 'changed_by' => null, 'was_starts_at' => $shift->starts_at->subHour(), 'was_ends_at' => $shift->ends_at]);

        $this->home($this->coordinator)->assertSeeTextInOrder(['Needs attention', 'Your next shifts', 'Still works for me', 'Saturday, October 17', 'Time changed']);
    }

    public function test_a_time_change_question_is_a_heading_inside_your_next_shifts(): void
    {
        $shift = $this->shift('2026-10-17');
        $this->on($shift, $this->coordinator);
        ChangeNotice::create(['batch' => (string) Str::ulid(), 'user_id' => $this->coordinator->id, 'shift_id' => $shift->id, 'changed_by' => null, 'was_starts_at' => $shift->starts_at->subHour(), 'was_ends_at' => $shift->ends_at]);
        $volunteer = User::factory()->cleared()->create(['name' => 'Val Volunteer']);
        $this->on($shift, $volunteer);
        ChangeNotice::create(['batch' => (string) Str::ulid(), 'user_id' => $volunteer->id, 'shift_id' => $shift->id, 'changed_by' => null, 'was_starts_at' => $shift->starts_at->subHour(), 'was_ends_at' => $shift->ends_at]);

        $staff = $this->home($this->coordinator)->getContent();
        $this->assertMatchesRegularExpression('#<h2>Your next shifts</h2>\s*<section[^>]*>\s*<h3>[^<]+</h3>#', $staff);

        $this->assertMatchesRegularExpression('#<section class="card card-strong shift-section"[^>]*>\s*<h2>[^<]+</h2>#', $this->home($volunteer)->getContent());
    }

    public function test_a_status_message_shows(): void
    {
        $this->actingAs($this->coordinator)->withSession(['status' => "You're not on this shift anymore."])->get(route('home'))
            ->assertOk()->assertSee('<p role="status">', false)->assertSeeText("You're not on this shift anymore.");
    }

    public function test_leads_and_volunteers_keep_their_home(): void
    {
        foreach ([$this->withRole('Lee Lead', Role::AreaLead, $this->frontDesk), User::factory()->cleared()->create()] as $user) {
            $this->home($user)->assertSee('Open shifts you can claim')->assertDontSee('Needs attention')->assertDontSee('Manage');
        }
    }

    public function test_staff_home_runs_a_flat_number_of_queries(): void
    {
        $count = function (): int {
            $this->actingAs($this->coordinator->fresh());
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('home'))->assertOk();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };

        $this->shift('2026-10-15');
        $this->on($this->shift('2026-10-16'), $this->coordinator);
        $count(); // The first visit also records last_seen_at.
        $few = $count();

        for ($day = 15; $day <= 26; $day++) {
            $area = Area::factory()->create();
            $this->shift('2026-10-'.$day, '08:00', '09:00', $area);
            $this->on($this->shift('2026-10-'.$day, '10:00', '11:00', $area), $this->coordinator);
        }

        $this->assertSame($few, $count());
    }

    public function test_a_coordinator_who_released_a_shift_can_take_it_back_from_the_released_page(): void
    {
        $shift = $this->shift('2026-10-20');
        $this->on($shift, $this->coordinator);

        $this->actingAs($this->coordinator)->post(route('shifts.release', $shift), ['scope' => 'one'])->assertRedirect(route('shifts.released'));

        // Their Home has no list of open shifts, so the page links to the shift itself.
        $this->actingAs($this->coordinator)->get(route('shifts.released'))->assertOk()
            ->assertSee('Changed your mind?')
            ->assertSee('href="'.route('shifts.take', $shift).'"', false)
            ->assertDontSee('Open shifts you can claim');

        $this->actingAs($this->coordinator)->get(route('shifts.take', $shift))->assertOk()->assertSee('Can you make it after all?');
        $this->actingAs($this->coordinator)->post(route('shifts.take', $shift), ['how' => 'date'])->assertRedirect(route('shifts.taken', $shift));
        $this->assertTrue($shift->assignments()->where('user_id', $this->coordinator->id)->exists());
    }

    public function test_the_released_page_links_only_to_shifts_someone_was_asked_to_cover(): void
    {
        $first = $this->shift('2026-10-20');
        $second = $this->shift('2026-10-21');
        $covered = $this->shift('2026-10-22');
        $shadow = $this->shift('2026-10-23');
        foreach ([$first, $second, $covered] as $shift) {
            $this->on($shift, $this->coordinator);
        }
        $this->on($covered, $this->admin);
        $this->on($shadow, $this->coordinator, AssignmentType::Shadow);

        $this->actingAs($this->coordinator)->post(route('shifts.release', $first), ['scope' => 'range', 'from' => '2026-10-20', 'to' => '2026-10-23', 'confirm' => 1])->assertRedirect(route('shifts.released'));

        $this->actingAs($this->coordinator)->get(route('shifts.released'))->assertOk()
            ->assertSee('href="'.route('shifts.take', $first).'"', false)
            ->assertSee('href="'.route('shifts.take', $second).'"', false)
            ->assertDontSee(route('shifts.take', $covered), false)
            ->assertDontSee(route('shifts.take', $shadow), false);
    }
}
