<?php

namespace Tests\Browser\Screens;

use App\Actions\Accounts\InvitePerson;
use App\Actions\Accounts\IssueLoginLink;
use App\Emails\EmailCatalog;
use App\Enums\LoginLinkPurpose;
use App\Models\Area;
use App\Models\AreaClosure;
use App\Models\Assignment;
use App\Models\Shift;
use App\Models\SlotRegular;
use App\Models\User;
use App\Models\WeeklySlot;
use Database\Seeders\ExampleOrganizationSeeder as Example;
use Illuminate\Support\Facades\Password;
use Tests\Browser\SignInAccessibilityTest;
use Tests\Browser\VolunteerScreensAccessibilityTest;

/**
 * Every page someone can open, who opens it and how to reach it in the seeded example organization (Database\Seeders\ExampleOrganizationSeeder), for EveryScreenAccessibilityTest. tests/Feature/Screens/ScreenCatalogTest fails when a GET route has no entry here.
 *
 * A screen goes in one of three places: screens(), when a signed-in role (or a guest) can open it straight from an address; COVERED_BY, when it only shows partway through a flow another browser test walks; or EXEMPT, when it isn't a page at all.
 */
final class ScreenCatalog
{
    /** Who opens a screen: a guest, or one of the seeded accounts. */
    public const PEOPLE = [
        'volunteer' => Example::VOLUNTEER,
        'trainee' => Example::TRAINEE,
        'area_lead' => Example::AREA_LEAD,
        'coordinator' => Example::COORDINATOR,
        'admin' => Example::ADMIN,
        'needs_setup' => Example::NEEDS_SETUP,
    ];

    /**
     * Screens only reached partway through a flow, and the browser test method that reaches them and runs every check there.
     *
     * @var array<string, string>
     */
    public const COVERED_BY = [
        'two-factor.login' => SignInAccessibilityTest::class.'::test_the_code_screen',
        'changes.show' => VolunteerScreensAccessibilityTest::class.'::test_the_change_notice_page_open_confirmed_and_changed_again',
        'shifts.released' => VolunteerScreensAccessibilityTest::class.'::test_the_release_form_and_its_check_step',
        'shifts.taken' => VolunteerScreensAccessibilityTest::class.'::test_the_take_page_for_a_cover_request_and_its_yours',
    ];

    /**
     * GET routes that aren't pages, and why.
     *
     * @var array<string, string>
     */
    public const EXEMPT = [
        'health' => 'Laravel\'s health check for monitoring, a bare status page nobody reads.',
        'two-factor.qr-code' => 'JSON for the authenticator app setup screen.',
        'two-factor.secret-key' => 'JSON for the authenticator app setup screen.',
        'two-factor.recovery-codes' => 'JSON for the recovery codes screen.',
        'password.confirmation' => 'JSON saying whether the password was confirmed recently.',
        'dusk.login' => 'Laravel Dusk\'s own sign-in shortcut for browser tests, only registered outside production.',
        'dusk.logout' => 'Laravel Dusk\'s own sign-out shortcut for browser tests, only registered outside production.',
        'dusk.user' => 'Laravel Dusk\'s own "who is signed in" JSON for browser tests, only registered outside production.',
        'account.recovery-codes.finish' => 'Makes the new recovery codes and redirects to the codes screen, which SignInAccessibilityTest checks.',
    ];

    /**
     * Every screen opened straight from an address, keyed by route name (a variant adds " #" and a note). `as` is a key of PEOPLE, or guest. `url` builds the address from the seeded world when the test runs. `sees` is text that only shows when the screen is in the state worth checking, so a wrong record can't pass on an empty page. `width` is the window width, 1280 unless given. `confirm_password` means the screen asks for the password again first, so the test confirms it.
     *
     * @return array<string, array{as: string, url: \Closure(): string, sees: string, width?: int, confirm_password?: bool}>
     */
    public static function screens(): array
    {
        return [
            // Signing in, for guests.
            'login' => ['as' => 'guest', 'url' => fn () => route('login'), 'sees' => 'Sign in'],
            'password.request' => ['as' => 'guest', 'url' => fn () => route('password.request'), 'sees' => 'Reset your password'],
            'password.reset' => ['as' => 'guest', 'url' => fn () => route('password.reset', ['token' => Password::broker()->createToken(self::person('volunteer')), 'email' => Example::VOLUNTEER]), 'sees' => 'Choose a new password'],
            'login-link.show' => ['as' => 'guest', 'url' => fn () => app(IssueLoginLink::class)->handle(self::person('volunteer'), LoginLinkPurpose::SignIn), 'sees' => 'Sign in to'],
            'login-link.show #an invitation' => ['as' => 'guest', 'url' => fn () => self::invitationLink(), 'sees' => 'Welcome to'],
            'account.email.confirm' => ['as' => 'guest', 'url' => fn () => app(IssueLoginLink::class)->handle(self::person('volunteer'), LoginLinkPurpose::EmailChange, 'jamie.new@example.org'), 'sees' => 'Confirm your new address'],
            'account.email.identity' => ['as' => 'guest', 'url' => fn () => self::identityLink(), 'sees' => 'Confirm it\'s you'],

            // A volunteer's own screens.
            'home' => ['as' => 'volunteer', 'url' => fn () => route('home'), 'sees' => 'Your next shifts'],
            'home #on a phone' => ['as' => 'volunteer', 'url' => fn () => route('home'), 'sees' => 'Your next shifts', 'width' => 390],
            'my-shifts' => ['as' => 'volunteer', 'url' => fn () => route('my-shifts'), 'sees' => 'All my shifts'],
            'account.emails' => ['as' => 'volunteer', 'url' => fn () => route('account.emails'), 'sees' => 'Remind me before my shifts'],
            'account.show' => ['as' => 'volunteer', 'url' => fn () => route('account.show'), 'sees' => 'Sign-in and security'],
            'account.email.edit' => ['as' => 'volunteer', 'url' => fn () => route('account.email.edit'), 'sees' => 'Change my email address', 'confirm_password' => true],
            'calendar.week' => ['as' => 'volunteer', 'url' => fn () => route('calendar.week', ['date' => self::tuesdayDeskShift()->local_date->toDateString()]), 'sees' => 'You, Łucja N.'],
            'calendar.week #on a phone' => ['as' => 'volunteer', 'url' => fn () => route('calendar.week', ['date' => self::tuesdayDeskShift()->local_date->toDateString()]), 'sees' => 'You, Łucja N.', 'width' => 390],
            'calendar.day' => ['as' => 'volunteer', 'url' => fn () => route('calendar.day', ['date' => self::tuesdayDeskShift()->local_date->toDateString()]), 'sees' => 'You, Łucja N.'],
            'calendar.month' => ['as' => 'volunteer', 'url' => fn () => route('calendar.month'), 'sees' => 'Front desk'],
            'calendar.shift' => ['as' => 'volunteer', 'url' => fn () => route('calendar.shift', Example::releasableShiftOf(self::person('volunteer'))), 'sees' => 'Can\'t make it'],
            'shifts.release' => ['as' => 'volunteer', 'url' => fn () => route('shifts.release', Example::releasableShiftOf(self::person('volunteer'))), 'sees' => 'Can\'t make it'],
            'shifts.take' => ['as' => 'volunteer', 'url' => fn () => route('shifts.take', self::sundayDeskShift()), 'sees' => 'Claim this shift'],

            // Someone not cleared yet.
            'home #not cleared yet' => ['as' => 'trainee', 'url' => fn () => route('home'), 'sees' => 'Shadow spots open'],
            'shifts.shadow' => ['as' => 'trainee', 'url' => fn () => route('shifts.shadow', self::tuesdayDeskShift()), 'sees' => 'Can you shadow this one?'],

            // Someone with a role who hasn't finished setting up.
            'account.security' => ['as' => 'needs_setup', 'url' => fn () => route('account.security'), 'sees' => 'Connect an authenticator app'],

            // An area lead.
            'home #an area lead' => ['as' => 'area_lead', 'url' => fn () => route('home'), 'sees' => 'Open shifts you can claim'],
            'calendar.shift #an area lead in their area' => ['as' => 'area_lead', 'url' => fn () => route('calendar.shift', self::tuesdayDeskShift()), 'sees' => 'Remove from shift'],

            // A coordinator.
            'home #a coordinator' => ['as' => 'coordinator', 'url' => fn () => route('home'), 'sees' => 'Needs attention'],
            'calendar.week #a coordinator' => ['as' => 'coordinator', 'url' => fn () => route('calendar.week', ['date' => self::tuesdayDeskShift()->local_date->toDateString()]), 'sees' => 'Add a closure'],
            'calendar.shift #a coordinator' => ['as' => 'coordinator', 'url' => fn () => route('calendar.shift', self::tuesdayDeskShift()), 'sees' => 'Remove from shift'],
            'calendar.shift.remove-person' => ['as' => 'coordinator', 'url' => fn () => route('calendar.shift.remove-person', [self::tuesdayDeskShift(), 'assignment' => self::assignmentOf(self::tuesdayDeskShift(), 'volunteer')->id]), 'sees' => 'Jamie'],
            'calendar.add' => ['as' => 'coordinator', 'url' => fn () => route('calendar.add'), 'sees' => 'People needed'],
            'calendar.slots.create' => ['as' => 'coordinator', 'url' => fn () => route('calendar.slots.create', self::tuesdayDeskSlot()), 'sees' => 'Front desk'],
            'calendar.slots.edit' => ['as' => 'coordinator', 'url' => fn () => route('calendar.slots.edit', self::tuesdayDeskSlot()), 'sees' => 'Front desk'],
            'calendar.slots.regulars.create' => ['as' => 'coordinator', 'url' => fn () => route('calendar.slots.regulars.create', self::tuesdayDeskSlot()), 'sees' => 'Front desk'],
            'calendar.slots.regulars.end' => ['as' => 'coordinator', 'url' => fn () => route('calendar.slots.regulars.end', [self::tuesdayDeskSlot(), self::regularOf(self::tuesdayDeskSlot(), 'volunteer')]), 'sees' => 'Jamie'],
            'calendar.closures.create' => ['as' => 'coordinator', 'url' => fn () => route('calendar.closures.create'), 'sees' => 'Woodshop'],
            'calendar.closures.edit' => ['as' => 'coordinator', 'url' => fn () => route('calendar.closures.edit', AreaClosure::query()->firstOrFail()), 'sees' => 'Woodshop'],
            'calendar.areas.index' => ['as' => 'coordinator', 'url' => fn () => route('calendar.areas.index'), 'sees' => 'Electronics'],
            'calendar.areas.create' => ['as' => 'coordinator', 'url' => fn () => route('calendar.areas.create'), 'sees' => 'Add an area'],
            'calendar.areas.edit' => ['as' => 'coordinator', 'url' => fn () => route('calendar.areas.edit', Area::where('name', 'Front desk')->firstOrFail()), 'sees' => 'Edit Front desk'],
            'people.index' => ['as' => 'coordinator', 'url' => fn () => route('people.index'), 'sees' => 'Jamie'],
            'people.invite' => ['as' => 'coordinator', 'url' => fn () => route('people.invite'), 'sees' => 'Invite someone'],
            'people.invite-everyone' => ['as' => 'coordinator', 'url' => fn () => route('people.invite-everyone'), 'sees' => 'Invite 1 person?'],
            'people.show' => ['as' => 'coordinator', 'url' => fn () => route('people.show', self::person('volunteer')), 'sees' => 'Jamie Lee'],
            'people.move-back' => ['as' => 'coordinator', 'url' => fn () => route('people.move-back', self::person('volunteer')), 'sees' => 'back to shadowing'],
            'people.remove' => ['as' => 'coordinator', 'url' => fn () => route('people.remove', User::where('email', 'sam@example.org')->firstOrFail()), 'sees' => 'Remove Sam Whitfield'],
            'change-log.index' => ['as' => 'coordinator', 'url' => fn () => route('change-log.index'), 'sees' => 'Change log'],
            'emails.index' => ['as' => 'coordinator', 'url' => fn () => route('emails.index'), 'sees' => 'Emails we send'],
            'emails.edit' => ['as' => 'coordinator', 'url' => fn () => route('emails.edit', 'cover_request'), 'sees' => (string) EmailCatalog::find('cover_request')?->title],

            // An admin.
            'home #an admin' => ['as' => 'admin', 'url' => fn () => route('home'), 'sees' => 'Needs attention'],
            'settings' => ['as' => 'admin', 'url' => fn () => route('settings'), 'sees' => 'Organization settings'],
            'people.security' => ['as' => 'admin', 'url' => fn () => route('people.security', self::person('coordinator')), 'sees' => 'Jordan Ellis'],
            'password.confirm' => ['as' => 'admin', 'url' => fn () => route('password.confirm'), 'sees' => 'Confirm it\'s you'],
        ];
    }

    public static function person(string $as): User
    {
        return User::where('email', self::PEOPLE[$as])->firstOrFail();
    }

    /** An invitation for the person not invited yet, made the way a coordinator's invite makes it. */
    private static function invitationLink(): string
    {
        $person = User::where('email', Example::NOT_INVITED)->firstOrFail();
        app(InvitePerson::class)->handle(self::person('admin'), $person);

        return app(IssueLoginLink::class)->handle($person->refresh(), LoginLinkPurpose::Invitation);
    }

    /** The "confirm it's you" link is only for someone with no password and no two-factor, which nobody seeded has, so Sam's password is taken away first. */
    private static function identityLink(): string
    {
        $person = User::where('email', 'sam@example.org')->firstOrFail();
        $person->forceFill(['password' => null])->save();

        return app(IssueLoginLink::class)->handle($person, LoginLinkPurpose::ConfirmIdentity);
    }

    /** The Tuesday front desk slot, which has Jamie (the example volunteer) and Łucja as regulars and a shadow spot. */
    private static function tuesdayDeskSlot(): WeeklySlot
    {
        return WeeklySlot::query()->whereRelation('area', 'name', 'Front desk')->where('weekday', 2)->firstOrFail();
    }

    /** The next Tuesday front desk shift more than a day away that nobody has released, so both regulars are on it and its shadow spot is open. The seeded cover request is on one of the first two Tuesdays, and which one depends on the day the tests run. */
    private static function tuesdayDeskShift(): Shift
    {
        return self::tuesdayDeskSlot()->shifts()->whereNull('cancelled_at')->where('starts_at', '>', now()->addDay())->whereDoesntHave('coverRequests')->orderBy('starts_at')->firstOrFail();
    }

    /** The next Sunday front desk shift, which has no regular, so the example volunteer can claim it. */
    private static function sundayDeskShift(): Shift
    {
        return WeeklySlot::query()->whereRelation('area', 'name', 'Front desk')->where('weekday', 0)->firstOrFail()
            ->shifts()->whereNull('cancelled_at')->where('starts_at', '>', now()->addDay())->orderBy('starts_at')->firstOrFail();
    }

    private static function assignmentOf(Shift $shift, string $as): Assignment
    {
        return $shift->assignments()->where('user_id', self::person($as)->id)->firstOrFail();
    }

    private static function regularOf(WeeklySlot $slot, string $as): SlotRegular
    {
        return SlotRegular::query()->where('weekly_slot_id', $slot->id)->where('user_id', self::person($as)->id)->firstOrFail();
    }
}
