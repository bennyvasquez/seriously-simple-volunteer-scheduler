<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;

/**
 * "Make new recovery codes" on Sign-in and security, in one press even when the password check comes first (#16).
 *
 * Fortify's own route is a POST behind `password.confirm`, and that middleware remembers only GET addresses to come back to, so after the password check the person landed back on Sign-in and security with no new codes. Here the press only notes that codes were asked for and goes to a GET finishing step. That step sits behind `password.confirm`, so the check comes back to it, and it makes the codes only when the note is there and less than 10 minutes old, then forgets the note, so reloading it or following a link to it makes nothing.
 */
class RecoveryCodesController extends Controller
{
    private const REQUESTED = 'recovery_codes.requested';

    /** How long a press waits for the password check. Long enough to find a password, short enough that a press someone walked away from can't make codes later in the session. */
    private const WAIT_SECONDS = 600;

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        // Only people with two-factor have codes to replace; the button shows only for them.
        if (! $user->hasEnabledTwoFactorAuthentication()) {
            return redirect()->route('account.show');
        }

        $request->session()->put(self::REQUESTED, ['user' => $user->id, 'at' => now()->getTimestamp()]);

        return redirect()->route('account.recovery-codes.finish');
    }

    public function finish(Request $request, GenerateNewRecoveryCodes $generate): RedirectResponse
    {
        $user = $request->user();

        $requested = $request->session()->pull(self::REQUESTED);
        $pressed = is_array($requested) && ($requested['user'] ?? null) === $user->id && now()->getTimestamp() - (int) ($requested['at'] ?? 0) <= self::WAIT_SECONDS;

        if (! $pressed || ! $user->hasEnabledTwoFactorAuthentication()) {
            return redirect()->route('account.show');
        }

        // Fortify's action fires RecoveryCodesGenerated, which writes the change log entry (AppServiceProvider).
        $generate($user);

        // The status Fortify flashes itself, which Sign-in and security answers by showing the codes once (AccountController::show).
        return redirect()->route('account.show')->with('status', 'recovery-codes-generated');
    }
}
