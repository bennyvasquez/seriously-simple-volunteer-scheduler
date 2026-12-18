<?php

namespace App\Enums;

enum LoginLinkPurpose: string
{
    case Invitation = 'invitation';
    case SignIn = 'sign_in';
    /** Emailed to the current address of someone without a password, so they can confirm it's them before changing their address. */
    case ConfirmIdentity = 'confirm_identity';
    /** Emailed to a new address; opening it makes the change. */
    case EmailChange = 'email_change';

    public function lifetimeInMinutes(): int
    {
        return match ($this) {
            self::Invitation => 7 * 24 * 60,
            self::SignIn, self::ConfirmIdentity => 15,
            self::EmailChange => 60,
        };
    }

    /** How long the link works, in words for a person, such as "7 days" or "15 minutes". */
    public function lifetimeInWords(): string
    {
        $minutes = $this->lifetimeInMinutes();

        [$count, $unit] = match (true) {
            $minutes % (24 * 60) === 0 => [intdiv($minutes, 24 * 60), 'day'],
            $minutes % 60 === 0 => [intdiv($minutes, 60), 'hour'],
            default => [$minutes, 'minute'],
        };

        return $count.' '.($count === 1 ? $unit : $unit.'s');
    }

    /** The kinds of link the sign-in link page accepts. The others only work on their own pages. */
    public static function forLoggingIn(): array
    {
        return [self::Invitation, self::SignIn];
    }
}
