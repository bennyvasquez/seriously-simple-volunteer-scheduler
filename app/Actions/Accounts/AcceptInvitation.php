<?php

namespace App\Actions\Accounts;

use App\Models\ChangeLogEntry;
use App\Models\User;
use App\Support\Deadlocks;
use Illuminate\Support\Facades\DB;

/**
 * Accepts an invitation once the sign-in it started finishes, two-factor included: confirms the person's address and logs user.accepted_invitation, by them and about them. The `Login` listener in AppServiceProvider calls it when the session's `login.invitation` marker names the person who just logged in, so an invitation abandoned at the code screen isn't accepted. Someone whose address is already confirmed has nothing to accept, so a second login logs nothing.
 */
class AcceptInvitation
{
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user) {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($locked->email_verified_at !== null) {
                return;
            }

            $locked->forceFill(['email_verified_at' => now()]);
            $changes = ChangeLogEntry::changesOf($locked);
            $locked->save();

            ChangeLogEntry::record($locked, 'user.accepted_invitation', $locked, changes: $changes);

            $user->setAttribute('email_verified_at', $locked->email_verified_at);
            $user->syncOriginalAttribute('email_verified_at');
        }, Deadlocks::RETRIES);
    }
}
