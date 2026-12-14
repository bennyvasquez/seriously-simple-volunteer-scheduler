<?php

namespace App\Notifications;

use Illuminate\Support\HtmlString;

/**
 * The links emails use for pages they name, for the variables `{home_link}`, `{my_shifts_link}` and `{schedule_link}`. The text is the page's name as the app shows it, so it isn't a line anyone edits. Someone who isn't signed in is asked to first, then comes back to the page.
 */
final class PageLink
{
    public static function home(): HtmlString
    {
        return EmailText::link('Home', route('home'));
    }

    public static function myShifts(): HtmlString
    {
        return EmailText::link('All my shifts', route('my-shifts'));
    }

    public static function schedule(): HtmlString
    {
        return EmailText::link('Schedule', route('calendar.week'));
    }
}
