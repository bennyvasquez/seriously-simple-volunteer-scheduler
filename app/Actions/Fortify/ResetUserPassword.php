<?php

namespace App\Actions\Fortify;

use App\Actions\Accounts\SignOutEverywhere;
use App\Models\ChangeLogEntry;
use App\Models\User;
use App\Notifications\PasswordChangedNotification;
use App\Support\Deadlocks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    public function __construct(private SignOutEverywhere $signOutEverywhere) {}

    /**
     * Validate and reset the user's forgotten password.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, [
            'password' => $this->passwordRules(),
        ])->validate();

        // A reset uses only the inbox, so the emailed two-factor code stays off until the next app or recovery code login (spec section 13).
        DB::transaction(function () use ($user, $input) {
            // Changes a locked copy, never the caller's, so a deadlock retry starts again from what the database holds.
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $locked->forceFill([
                'password' => Hash::make($input['password']),
                'password_reset_at' => now(),
            ]);
            $changes = ChangeLogEntry::changesOf($locked);
            $locked->save();

            ChangeLogEntry::record($locked, 'user.password_reset', $locked, changes: $changes);

            // Every device is signed out, including any that had the old password.
            $this->signOutEverywhere->handle($locked);
            $user->setRawAttributes($locked->getAttributes(), true);
        }, Deadlocks::RETRIES);

        // A new session id, so the old one can't be reused.
        if (request()->hasSession()) {
            request()->session()->regenerate(true);
        }

        // After the response: the new password is already saved, so a mail server failure is logged instead of shown to the person.
        defer(fn () => $user->notify(new PasswordChangedNotification));
    }
}
