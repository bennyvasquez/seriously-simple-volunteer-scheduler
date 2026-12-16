<?php

namespace Tests\Browser;

use Database\Seeders\ExampleOrganizationSeeder as Example;
use Laravel\Dusk\Browser;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Tests\Browser\Concerns\ChecksScreens;
use Tests\Browser\Screens\ScreenCatalog;
use Tests\DuskTestCase;

/**
 * Every screen in ScreenCatalog, opened by the person it's for, gets every automated check: axe's WCAG 2.1 A and AA rules and one h1, nothing cut off at its own size, reflow at 320 pixels wide, wider text spacing, the browser's large text setting, and the keyboard. Each role's screens run in one test, which lists every problem it found, so one run says everything there is to fix. What a tool can't tell (whether a screen reader reads a screen in a sensible order) is in issue #1, for a person to check.
 */
class EveryScreenAccessibilityTest extends DuskTestCase
{
    use ChecksScreens;

    public function test_guest_screens(): void
    {
        $this->checkScreensFor('guest');
    }

    public function test_volunteer_screens(): void
    {
        $this->checkScreensFor('volunteer');
    }

    public function test_trainee_screens(): void
    {
        $this->checkScreensFor('trainee');
    }

    public function test_area_lead_screens(): void
    {
        $this->checkScreensFor('area_lead');
    }

    public function test_coordinator_screens(): void
    {
        $this->checkScreensFor('coordinator');
    }

    public function test_admin_screens(): void
    {
        $this->checkScreensFor('admin');
    }

    public function test_needs_setup_screens(): void
    {
        $this->checkScreensFor('needs_setup');
    }

    /**
     * 403 and 404 are reached for real. 419, 429, 500 and 503 can't be caused on purpose here, so each is rendered on the server and written into a page on this site, where the stylesheet loads the way it does for the real thing.
     */
    public function test_error_pages(): void
    {
        $this->browse(function (Browser $browser) {
            $problems = [];

            $browser->resize(1280, 900)->visit('/no-such-page');
            $problems = [...$problems, ...$this->checkPage($browser, '404', 'We can\'t find that page')];

            $browser->loginAs(ScreenCatalog::person('volunteer'))->visit(route('people.index'));
            $problems = [...$problems, ...$this->checkPage($browser, '403', 'You can\'t open this page')];

            $browser->logout();

            // Each page's heading, so a page that failed to be written in can't pass as the login page underneath.
            $rendered = [
                '419' => [view('errors.419')->render(), 'This page was open too long'],
                '429' => [view('errors.429', ['exception' => new TooManyRequestsHttpException(300)])->render(), 'Too many tries'],
                '500' => [view('errors.500')->render(), 'Something went wrong'],
                '503' => [view('errors.503')->render(), 'We\'re being updated'],
            ];

            foreach ($rendered as $status => [$html, $heading]) {
                $browser->visit(route('login'));
                $browser->driver->executeScript('document.open(); document.write(arguments[0]); document.close();', [$html]);
                $problems = [...$problems, ...$this->checkPage($browser, $status, $heading)];
            }

            $this->assertSame([], $problems, "Accessibility problems on the error pages:\n".implode("\n", $problems));
        });
    }

    private function checkScreensFor(string $as): void
    {
        $screens = array_filter(ScreenCatalog::screens(), fn (array $screen) => $screen['as'] === $as);
        $this->assertNotEmpty($screens, "ScreenCatalog has no screens for {$as}.");

        $this->browse(function (Browser $browser) use ($as, $screens) {
            if ($as !== 'guest') {
                $browser->loginAs(ScreenCatalog::person($as));
            }

            $problems = [];

            foreach ($screens as $name => $screen) {
                if ($screen['confirm_password'] ?? false) {
                    $browser->visit(route('password.confirm'))->type('password', Example::password())->press('Confirm')->waitUntilMissingText('Confirm it\'s you');
                }

                $browser->resize($screen['width'] ?? 1280, 900)->visit($screen['url']());
                $problems = [...$problems, ...$this->checkPage($browser, $name, $screen['sees'])];
            }

            $this->assertSame([], $problems, "Accessibility problems on {$as} screens:\n".implode("\n", $problems));
        });
    }

    /**
     * Every check on the page the browser is on, each problem starting with the screen's name. A page that doesn't show the text that proves it's in the right state is reported and not checked further, since checking the wrong page proves nothing.
     *
     * @return list<string>
     */
    private function checkPage(Browser $browser, string $name, ?string $sees): array
    {
        if ($sees !== null && ! str_contains((string) $browser->driver->executeScript('return document.body.innerText;'), $sees)) {
            return ["{$name}: doesn't show \"{$sees}\", so it wasn't checked (at {$browser->driver->getCurrentURL()})"];
        }

        return array_map(fn (string $problem) => "{$name}: {$problem}", $this->screenProblems($browser));
    }
}
