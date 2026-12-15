<?php

namespace Tests\Browser;

use Database\Seeders\ExampleOrganizationSeeder as Example;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\ChecksAccessibility;
use Tests\Browser\Screens\ScreenCatalog;
use Tests\DuskTestCase;

/**
 * A form sent back with errors: axe still passes, every field with an error says so (`aria-invalid`) and is tied to its message (`aria-describedby`), and the focus is on the first field with an error, so someone using a keyboard or a screen reader lands on it and hears what's wrong. The browser's own checks (`required`, `min`) are turned off first, so the server's answer is what's tested.
 */
class FormErrorAccessibilityTest extends DuskTestCase
{
    use ChecksAccessibility;

    public function test_logging_in_with_the_wrong_password(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit(route('login'))->type('email', Example::VOLUNTEER)->type('password', 'not-the-password-1');
            $this->submit($browser, 'Sign in with my password');
            $this->assertErrorsAreAccessible($browser);
        });
    }

    public function test_asking_for_a_reset_link_with_no_address(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit(route('password.request'));
            $this->submit($browser, 'Email me a reset link');
            $this->assertErrorsAreAccessible($browser);
        });
    }

    public function test_settings_with_no_weeks_ahead(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->loginAs(ScreenCatalog::person('admin'))->visit(route('settings'))->type('weeks_ahead', '0');
            $this->submit($browser, 'Save settings');
            $this->assertErrorsAreAccessible($browser);
        });
    }

    public function test_adding_a_shift_nobody_is_needed_for(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->loginAs(ScreenCatalog::person('coordinator'))->visit(route('calendar.add'))->type('people_needed', '0');
            $this->submit($browser, 'Save');
            $this->assertErrorsAreAccessible($browser);
        });
    }

    public function test_adding_a_shift_in_an_area_that_isnt_there(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->loginAs(ScreenCatalog::person('coordinator'))->visit(route('calendar.add'));
            // An area removed while the form was open.
            $browser->driver->executeScript('document.querySelector("#area option:checked").value = "999999";');
            $this->submit($browser, 'Save');
            $this->assertErrorsAreAccessible($browser);
        });
    }

    public function test_releasing_several_dates_with_none_picked(): void
    {
        $volunteer = ScreenCatalog::person('volunteer');

        $this->browse(function (Browser $browser) use ($volunteer) {
            $browser->loginAs($volunteer)->visit(route('shifts.release', Example::releasableShiftOf($volunteer)))->radio('scope', 'range')->clear('from')->clear('to');
            $this->submit($browser, 'Release this shift');
            $this->assertErrorsAreAccessible($browser);
        });
    }

    public function test_inviting_someone_with_a_bad_address(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->loginAs(ScreenCatalog::person('coordinator'))->visit(route('people.invite'))->type('name', 'Robin')->type('email', 'not-an-address');
            $this->submit($browser, 'Send the invitation');
            $this->assertErrorsAreAccessible($browser);
        });
    }

    public function test_changing_my_email_to_a_bad_address(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->loginAs(ScreenCatalog::person('volunteer'))
                ->visit(route('password.confirm'))->type('password', Example::password())->press('Confirm')->waitUntilMissingText('Confirm it\'s you')
                ->visit(route('account.email.edit'))->type('email', 'not-an-address');
            $this->submit($browser, 'Send the link');
            $this->assertErrorsAreAccessible($browser);
        });
    }

    /** Turns off the browser's own form checks, then presses the button and waits for the page that comes back. */
    private function submit(Browser $browser, string $button): void
    {
        $browser->driver->executeScript('document.querySelectorAll("form").forEach((form) => form.noValidate = true); window.__before = true;');
        $browser->press($button)->waitUntil('!window.__before');
    }

    private function assertErrorsAreAccessible(Browser $browser): void
    {
        $this->assertSame([], $this->accessibilityProblems($browser));

        $fields = $browser->driver->executeScript(<<<'JS'
            return [...document.querySelectorAll('[aria-invalid="true"]')].map((field) => ({
                name: field.name || field.id,
                message: (field.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean)
                    .map((id) => document.getElementById(id)).filter((el) => el && el.checkVisibility())
                    .map((el) => el.textContent.trim()).join(' '),
            }));
            JS);

        $this->assertNotEmpty($fields, 'The page came back with no field marked as having an error.');

        foreach ($fields as $field) {
            $this->assertNotSame('', $field['message'], "The field {$field['name']} has an error, but no visible message is tied to it with aria-describedby.");
        }

        $focused = $browser->driver->executeScript('return document.activeElement === document.querySelector(\'[aria-invalid="true"]\') ? null : (document.activeElement.name || document.activeElement.id || document.activeElement.tagName);');
        $this->assertNull($focused, "The focus is on {$focused}, not on the first field with an error ({$fields[0]['name']}).");
    }
}
