<?php

namespace App\Actions\Accounts;

use App\Actions\Scheduling\ReleaseFutureSchedule;
use App\Models\Assignment;
use App\Models\ChangeLogEntry;
use App\Models\Organization;
use App\Models\User;
use App\Support\Deadlocks;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Removes someone who asked to be removed (spec section 13, "People leaving"). First ReleaseFutureSchedule removes them from every shift that hasn't started and ends their regular slots, without emailing them, in its own transaction. Then their shifts, regular slots, cover requests and change log entries move onto the one shared "Removed person" record, their name, email address and membership ID are scrubbed from the change log (including the release's entries), and their own row is deleted, so nothing left can tell one removed person from another. It can't be undone. If someone put them on a shift or made them a regular between the two steps, the removal is refused with a message written to be shown on screen, and trying again releases that too.
 */
class RemovePerson
{
    public function __construct(private readonly ReleaseFutureSchedule $releaseFutureSchedule) {}

    public function handle(User $actor, User $person): void
    {
        Gate::forUser($actor)->authorize('manage', $person);

        $this->releaseFutureSchedule->handle($actor, $person, 'user.removed');

        DB::transaction(function () use ($actor, $person) {
            // Locking the row also holds back anyone putting them on a shift or a slot meanwhile: adding that row needs a shared lock on this one for its foreign key, and once this commits the row is gone, so the add fails instead of landing on the removed person.
            $locked = User::query()->whereKey($person->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('manage', $locked);

            $refusal = self::refusal($locked);

            if ($refusal !== null) {
                throw new DomainException($refusal);
            }

            $removed = User::removedPerson();

            // First, while the change log still points at this person's id, because that's how it finds their entries.
            ChangeLogEntry::forgetPersonalDetailsOf($locked);
            $this->repointIdsInsideEntries($locked, $removed);

            DB::table('assignments')->where('user_id', $locked->id)->update(['user_id' => $removed->id]);
            DB::table('slot_regulars')->where('user_id', $locked->id)->update(['user_id' => $removed->id]);
            DB::table('cover_requests')->where('released_by', $locked->id)->update(['released_by' => $removed->id]);
            DB::table('cover_requests')->where('filled_by', $locked->id)->update(['filled_by' => $removed->id]);
            DB::table('change_notices')->where('user_id', $locked->id)->update(['user_id' => $removed->id]);
            DB::table('change_notices')->where('changed_by', $locked->id)->update(['changed_by' => $removed->id]);
            DB::table('change_log')->where('actor_id', $locked->id)->update(['actor_id' => $removed->id]);
            DB::table('change_log')->where('affected_user_id', $locked->id)->update(['affected_user_id' => $removed->id]);
            DB::table('change_log')->where('subject_type', $locked->getMorphClass())->where('subject_id', $locked->id)->update(['subject_id' => $removed->id]);

            DB::table('sessions')->where('user_id', $locked->id)->delete();
            DB::table('password_reset_tokens')->where('email', $locked->email)->delete();
            // Sign-in links and role assignments go with the row.
            DB::table('users')->where('id', $locked->id)->delete();

            ChangeLogEntry::record($actor, 'user.removed', $removed);
        }, Deadlocks::RETRIES);
    }

    /** Why this person can't be removed, or null when they can. A safety net: the release in handle() clears their future schedule first, so this only speaks when something was added to it in between. */
    public static function refusal(User $person): ?string
    {
        $futureShifts = Assignment::query()
            ->where('user_id', $person->id)
            ->whereHas('shift', fn ($shift) => $shift->whereNull('cancelled_at')->where('starts_at', '>', now()))
            ->exists();

        $today = Organization::current()->today()->toDateString();
        $stillRegular = $person->regulars()
            ->currentOrFuture($today)
            ->whereHas('weeklySlot', fn ($slot) => $slot->where(fn ($valid) => $valid->whereNull('valid_until')->orWhere('valid_until', '>=', $today)))
            ->exists();

        if ($futureShifts || $stillRegular) {
            return 'Something was added to '.$person->shortName().'\'s schedule while removing them. Try again.';
        }

        return null;
    }

    /** Ids stored inside entries rather than in their columns: a person's id in `changes` (an assignment or regular's user_id, a cover request's released_by or filled_by), in the list of people told about a cancelled shift, and in the regulars put back on a shift a slot change brought back. Written with the query builder, the same way forgetPersonalDetailsOf() writes, because the model refuses edits. */
    private function repointIdsInsideEntries(User $person, User $removed): void
    {
        // Relies on every entry with one of these ids in its changes being recorded with about: the person (PutOnShift and AddRegular do, and releasing and taking a shift must), so it's found by affected_user_id.
        $about = DB::table('change_log')->where('affected_user_id', $person->id)->whereNotNull('changes')->get(['id', 'changes']);

        foreach ($about as $row) {
            $changes = json_decode($row->changes, true);
            $touched = false;

            // user_id for assignments and regulars, released_by and filled_by for cover requests.
            foreach (['user_id', 'released_by', 'filled_by'] as $key) {
                foreach (['old', 'new'] as $side) {
                    if (isset($changes[$key][$side]) && (int) $changes[$key][$side] === $person->id) {
                        $changes[$key][$side] = $removed->id;
                        $touched = true;
                    }
                }
            }

            if ($touched) {
                DB::table('change_log')->where('id', $row->id)->update(['changes' => json_encode($changes)]);
            }
        }

        // Who was told about a cancelled shift (CancelShift, CreateClosure), and which regulars a slot change put back on a shift it brought back (UpdateWeeklySlot).
        foreach (['shift.cancelled' => 'people', 'shift.updated' => 'added_regular_ids'] as $action => $key) {
            $rows = DB::table('change_log')->where('action', $action)->whereJsonContains('details->'.$key, $person->id)->get(['id', 'details']);

            foreach ($rows as $row) {
                $details = json_decode($row->details, true);
                $details[$key] = array_map(fn ($id) => (int) $id === $person->id ? $removed->id : $id, $details[$key]);
                DB::table('change_log')->where('id', $row->id)->update(['details' => json_encode($details)]);
            }
        }
    }
}
