<?php

namespace Tests\Feature\Calendar;

use App\Actions\Accounts\GrantRole;
use App\Actions\Scheduling\CreateOneTimeShift;
use App\Calendar\NeedsAttention;
use App\Enums\AssignmentType;
use App\Enums\Role;
use App\Enums\SlotFrequency;
use App\Models\Area;
use App\Models\Assignment;
use App\Models\Organization;
use App\Models\Shift;
use App\Models\User;
use App\Models\WeeklySlot;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

/** What Home needs from the Needs attention list: each item's kind, its wording there, and the groups cut to size. CalendarViewTest and ClearanceScreenTest cover the calendar sidebar's wording. */
class NeedsAttentionTest extends TestCase
{
    use RefreshDatabase;

    private const TIMEZONE = 'America/Detroit';

    private Area $frontDesk;

    private User $coordinator;

    protected function setUp(): void
    {
        parent::setUp();

        // Wednesday, October 14, 2026, 9am in Detroit.
        $this->travelTo(CarbonImmutable::parse('2026-10-14 09:00', self::TIMEZONE));
        Organization::factory()->create(['timezone' => self::TIMEZONE, 'weeks_ahead' => 8, 'required_shadow_shifts' => 1]);
        $this->frontDesk = Area::factory()->create(['name' => 'Front desk']);
        $this->coordinator = User::factory()->create(['name' => 'Chris Coordinator']);
        app(GrantRole::class)->handle(null, $this->coordinator, Role::Coordinator);
    }

    private function shift(string $date, string $from, string $to, int $needed = 1): Shift
    {
        return app(CreateOneTimeShift::class)->handle($this->coordinator, $this->frontDesk, $date, $from, $to, $needed, 1, null);
    }

    private function readyForReview(string $name): User
    {
        $person = User::factory()->create(['name' => $name, 'cleared_at' => null]);
        $done = Shift::create(['area_id' => $this->frontDesk->id, 'local_date' => '2026-10-13', 'starts_at' => '2026-10-13 18:00:00', 'ends_at' => '2026-10-13 20:00:00', 'people_needed' => 1, 'shadow_spots' => 1]);
        Assignment::create(['shift_id' => $done->id, 'user_id' => $person->id, 'type' => AssignmentType::Shadow]);

        return $person;
    }

    private function slot(array $values = []): WeeklySlot
    {
        return WeeklySlot::factory()->create($values + ['area_id' => $this->frontDesk->id, 'weekday' => 4, 'start_time' => '18:30', 'end_time' => '21:30']);
    }

    /** @return Collection<int, array<string, mixed>> */
    private function items(): Collection
    {
        return NeedsAttention::for(Organization::current(), [$this->frontDesk->id], [], $this->coordinator);
    }

    /** @return list<array{string, string}> */
    private function homeWording(): array
    {
        return $this->items()->map(fn (array $item) => [$item['home_label'], $item['home_detail']])->all();
    }

    public function test_each_item_says_what_kind_it_is(): void
    {
        $this->shift('2026-10-17', '13:00', '17:00');
        $this->readyForReview('Jamie Example');
        $this->slot();

        $this->assertSame(['shift', 'review', 'slot'], $this->items()->pluck('kind')->all());
    }

    public function test_home_wording(): void
    {
        $this->shift('2026-10-14', '17:00', '20:00');
        $this->shift('2026-10-17', '13:00', '17:00', 2);
        $this->readyForReview('Jamie Example');
        $this->slot(['weekday' => 2, 'start_time' => '18:00', 'end_time' => '21:00', 'frequency' => SlotFrequency::EveryOtherWeek, 'anchor_date' => '2026-10-20']);
        $this->slot();

        $this->assertSame([
            ['Today, 5 to 8pm', 'Front desk, 1 open, starts today'],
            ['Sat Oct 17, 1 to 5pm', 'Front desk, 2 open'],
            ['Jamie E.', 'Shadow shifts done'],
            ['Front desk', 'Every other Tuesday, 6 to 9pm'],
            ['Front desk', 'Thursdays, 6:30 to 9:30pm'],
        ], $this->homeWording());
    }

    public function test_today_follows_the_organizations_time_zone(): void
    {
        // 9pm in Detroit is already October 15 in UTC.
        $this->travelTo(CarbonImmutable::parse('2026-10-14 21:00', self::TIMEZONE));
        $this->shift('2026-10-14', '22:00', '23:00');
        $this->shift('2026-10-15', '10:00', '11:00');

        $this->assertSame(['Today, 10 to 11pm', 'Thu Oct 15, 10 to 11am'], array_column($this->homeWording(), 0));
    }

    public function test_groups_show_four_and_count_the_rest(): void
    {
        $items = collect(['shift' => 6, 'review' => 6, 'slot' => 5])
            ->flatMap(fn (int $count, string $kind) => array_map(fn (int $number) => ['kind' => $kind, 'number' => $number], range(1, $count)))
            ->values();

        $groups = NeedsAttention::grouped($items);

        $this->assertSame([1, 2, 3, 4], $groups['shifts']->pluck('number')->all());
        $this->assertSame(2, $groups['more_shifts']);
        $this->assertSame([1, 2, 3, 4, 5, 6], $groups['review']->pluck('number')->all());
        $this->assertSame([1, 2, 3, 4], $groups['slots']->pluck('number')->all());
        $this->assertSame(1, $groups['more_slots']);
    }

    public function test_grouping_nothing_gives_empty_groups(): void
    {
        $groups = NeedsAttention::grouped(collect());

        $this->assertTrue($groups['shifts']->isEmpty() && $groups['review']->isEmpty() && $groups['slots']->isEmpty());
        $this->assertSame([0, 0], [$groups['more_shifts'], $groups['more_slots']]);
    }
}
