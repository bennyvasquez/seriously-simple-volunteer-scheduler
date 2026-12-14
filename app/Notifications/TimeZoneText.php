<?php

namespace App\Notifications;

use App\Models\Organization;
use Illuminate\Support\HtmlString;
use IntlTimeZone;

/**
 * How every email names the organization's time zone. An email that gives one time puts the name after it: "Thursday, October 22, 6:30 to 9:30pm (Eastern Time)". An email that gives several (a list of shifts, or a new time and the old one) says it once, below them: "All times are Eastern Time." Subjects leave it out, to stay short.
 */
final class TimeZoneText
{
    /** "Eastern Time" for America/Detroit, or the identifier when the system has no name for it. The organization's time zone unless one is given. */
    public static function name(?string $timezone = null): string
    {
        $timezone ??= Organization::current()->timezone;
        $name = (string) IntlTimeZone::createTimeZone($timezone)->getDisplayName(false, IntlTimeZone::DISPLAY_LONG_GENERIC, 'en_US');

        return $name !== '' ? $name : $timezone;
    }

    /** A time with the name after it, for an email that gives only one. */
    public static function after(string $when): string
    {
        return $when.' ('.self::name().')';
    }

    /** The time with the name after it when it's the email's only one, and as it is when allTimes() says it for all of them. */
    public static function afterOnly(string $when, int $times): string
    {
        return $times === 1 ? self::after($when) : $when;
    }

    /** "All times are Eastern Time.", from the wording of the email it's in ("cover_request"). */
    public static function allTimes(string $email): string|HtmlString
    {
        return EmailText::line($email.'.all_times', ['timezone' => self::name()]);
    }
}
