<?php

namespace App\Support;

/**
 * Puts the focus on the first field with an error when a form comes back, so someone using a keyboard or a screen reader lands on it and hears its message (tied to it with aria-describedby). It's the `autofocus` attribute, so it works with JavaScript off. Fields ask in the order the page shows them, and the first one with an error gets it; the answer is kept on the request, so each page starts fresh.
 */
final class ErrorFocus
{
    private const CLAIMED = 'error_focus.claimed';

    /** True for the first field on this page that has an error, and false for every field after it. */
    public static function first(bool $hasError): bool
    {
        if (! $hasError || request()->attributes->get(self::CLAIMED, false)) {
            return false;
        }

        request()->attributes->set(self::CLAIMED, true);

        return true;
    }
}
