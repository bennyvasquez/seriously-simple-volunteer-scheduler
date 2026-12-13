<?php

namespace App\Calendar;

use App\Cover\ShadowProgress;
use App\Enums\SlotFrequency;
use App\Models\Organization;
use App\Models\Shift;
use App\Models\User;
use App\Models\WeeklySlot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The sidebar's "Needs attention" list (plan decision): for the next 14 days, shifts with open places (marked urgent inside 24 hours) and rotation shifts nobody signed up for, then, for coordinators and admins, people who are Ready for review (spec section 9), then weekly slots with no regular. Home for coordinators and admins shows the same items in groups (grouped()), worded with `home_label` and `home_detail`.
 */
final class NeedsAttention
{
    public const DAYS = 14;

    /** How many open shifts, and how many weekly slots, Home shows before it counts the rest, so a busy week doesn't push everything else off the screen. */
    public const HOME_LIMIT = 4;

    /**
     * @param  array<string, mixed>  $linkQuery  Query kept on every link, such as the areas[] filter.
     * @param  ?User  $viewer  Ready for review is listed only when this is a coordinator or admin. It isn't about an area, so the area filter doesn't hide it.
     * @return Collection<int, array{kind: string, label: string, detail: string, home_label: string, home_detail: string, url: string, urgent: bool}>
     */
    public static function for(Organization $organization, array $areaIds, array $linkQuery = [], ?User $viewer = null): Collection
    {
        $timezone = $organization->timezone;
        $now = CarbonImmutable::now();
        $today = $organization->today()->toDateString();
        $tomorrow = $organization->today()->addDay()->toDateString();

        $shifts = Shift::query()
            ->active()
            ->whereIn('area_id', $areaIds)
            ->where('starts_at', '>', $now)
            ->where('starts_at', '<=', $now->addDays(self::DAYS))
            ->with(['area', 'assignments', 'weeklySlot'])
            ->orderBy('starts_at')
            ->get()
            ->filter(fn (Shift $shift) => $shift->openPlaces() > 0);

        $items = $shifts->map(function (Shift $shift) use ($timezone, $now, $today, $tomorrow, $linkQuery) {
            $date = $shift->local_date->toDateString();
            $urgent = $shift->isUrgent($now);

            if ($shift->weeklySlot?->is_rotation && $shift->filledCount() === 0) {
                $detail = $shift->area->name.' rotation, nobody signed up';
            } else {
                $detail = $shift->area->name.', '.$shift->openPlaces().' open';
            }

            if ($urgent) {
                $detail .= $date === $today ? ', starts today' : ($date === $tomorrow ? ', starts tomorrow' : ', starts soon');
            }

            $start = $shift->starts_at->setTimezone($timezone);

            return [
                'kind' => 'shift',
                'label' => $start->format('D M j').', '.TimeFormat::time($start),
                'detail' => $detail,
                'home_label' => ($date === $today ? 'Today' : $start->format('D M j')).', '.TimeFormat::range($start, $shift->ends_at->setTimezone($timezone)),
                'home_detail' => $detail,
                'url' => self::shiftUrl($shift, $linkQuery),
                'urgent' => $urgent,
            ];
        })->values();

        if ($viewer?->isCoordinator()) {
            $items = $items->concat(self::readyForReview());
        }

        return $items->concat(self::slotsWithoutRegular($today, $areaIds, $linkQuery));
    }

    /**
     * The items in Home's three groups. Open shifts and weekly slots stop at HOME_LIMIT, with a count of the rest. Ready for review has no limit, because no other page lists just those people.
     *
     * @param  Collection<int, covariant array<string, mixed>>  $items  From for().
     * @return array{shifts: Collection<int, array<string, mixed>>, more_shifts: int, review: Collection<int, array<string, mixed>>, slots: Collection<int, array<string, mixed>>, more_slots: int}
     */
    public static function grouped(Collection $items): array
    {
        $shifts = $items->where('kind', 'shift')->values();
        $slots = $items->where('kind', 'slot')->values();

        return [
            'shifts' => $shifts->take(self::HOME_LIMIT),
            'more_shifts' => max(0, $shifts->count() - self::HOME_LIMIT),
            'review' => $items->where('kind', 'review')->values(),
            'slots' => $slots->take(self::HOME_LIMIT),
            'more_slots' => max(0, $slots->count() - self::HOME_LIMIT),
        ];
    }

    /** @return Collection<int, array{kind: string, label: string, detail: string, home_label: string, home_detail: string, url: string, urgent: bool}> */
    private static function readyForReview(): Collection
    {
        return ShadowProgress::readyForReview()
            ->orderBy('name')
            ->get()
            ->map(fn (User $person) => [
                'kind' => 'review',
                'label' => 'Ready for review: '.$person->shortName(),
                'detail' => 'Shadow shifts done',
                'home_label' => $person->shortName(),
                'home_detail' => 'Shadow shifts done',
                'url' => route('people.show', $person),
                'urgent' => false,
            ]);
    }

    /** @return Collection<int, array{kind: string, label: string, detail: string, home_label: string, home_detail: string, url: string, urgent: bool}> */
    private static function slotsWithoutRegular(string $today, array $areaIds, array $linkQuery): Collection
    {
        $days = [];
        $first = CarbonImmutable::parse($today, 'UTC');
        for ($offset = 0; $offset < self::DAYS; $offset++) {
            $days[] = $first->addDays($offset)->toDateString();
        }

        return WeeklySlot::query()
            ->whereIn('area_id', $areaIds)
            ->where('is_rotation', false)
            ->where('valid_from', '<=', $days[self::DAYS - 1])
            ->where(fn ($query) => $query->whereNull('valid_until')->orWhere('valid_until', '>=', $today))
            // A regular counts only if they cover a date in the window.
            ->whereDoesntHave('regulars', fn ($query) => $query
                ->where('starts_on', '<=', $days[self::DAYS - 1])
                ->currentOrFuture($today))
            ->with('area')
            ->orderBy('weekday')
            ->orderBy('start_time')
            ->get()
            ->map(function (WeeklySlot $slot) use ($days, $linkQuery) {
                $next = collect($days)->first(fn (string $date) => $slot->occursOn($date));

                if ($next === null) {
                    return null;
                }

                $weekday = CarbonImmutable::parse($next)->format('l');
                $when = $slot->frequency === SlotFrequency::EveryOtherWeek ? 'every other '.$weekday : $weekday.'s';
                $time = TimeFormat::range(CarbonImmutable::parse($slot->start_time), CarbonImmutable::parse($slot->end_time));

                $area = (string) $slot->area->name;

                return [
                    'kind' => 'slot',
                    'label' => $area.', '.$when.' '.$time,
                    'detail' => 'No regular',
                    'home_label' => $area,
                    'home_detail' => ucfirst($when).', '.$time,
                    'url' => route('calendar.week', ['date' => $next] + $linkQuery),
                    'urgent' => false,
                ];
            })
            ->filter()
            ->values();
    }

    /** The shift's details. */
    private static function shiftUrl(Shift $shift, array $linkQuery): string
    {
        return route('calendar.shift', ['shift' => $shift] + $linkQuery);
    }
}
