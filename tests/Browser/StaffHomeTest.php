<?php

namespace Tests\Browser;

use App\Models\Area;
use App\Models\User;
use Database\Seeders\ExampleOrganizationSeeder;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\ChecksAccessibility;
use Tests\DuskTestCase;

/**
 * Home for coordinators and admins, and the areas pages it links to (wireframes 65 to 68), in a real browser: the order of the sections on a computer and a phone, adding an area from the list, a very long area name, and the accessibility checks.
 */
class StaffHomeTest extends DuskTestCase
{
    use ChecksAccessibility;

    private function admin(): User
    {
        return User::where('email', ExampleOrganizationSeeder::ADMIN)->firstOrFail();
    }

    /**
     * Where each section is, by its heading, in the order the page has them.
     *
     * @return array<string, array{top: float, left: float, right: float}>
     */
    private function sections(Browser $browser): array
    {
        // A list, because the driver puts an object's keys in alphabetical order.
        $sections = $browser->script('return [...document.querySelectorAll("main h2")].map((heading) => { const box = heading.closest("section").getBoundingClientRect(); return {heading: heading.firstChild.textContent.trim(), top: box.top, left: box.left, right: box.right}; })')[0];

        return array_column($sections, null, 'heading');
    }

    private function assertNoSidewaysScroll(Browser $browser, string $page): void
    {
        $this->assertTrue($browser->script('return document.documentElement.scrollWidth <= window.innerWidth')[0], $page.' scrolls sideways');
    }

    public function test_home_on_a_computer(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->resize(1280, 900)->loginAs($this->admin())->visit('/')->assertSee('Needs attention')->assertDontSee('Open shifts you can take')->screenshot('staff-home-1280');

            $sections = $this->sections($browser);
            $this->assertSame(['Needs attention', 'Your next shifts', 'Manage', 'Your account'], array_keys($sections));
            $this->assertGreaterThan($sections['Needs attention']['top'], $sections['Your next shifts']['top']);
            $this->assertGreaterThan($sections['Needs attention']['right'], $sections['Manage']['left']);
            $this->assertEqualsWithDelta($sections['Needs attention']['top'], $sections['Manage']['top'], 1);
            $this->assertAccessible($browser);
        });
    }

    public function test_home_on_a_phone(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->resize(390, 844)->loginAs($this->admin())->visit('/')->assertSee('Needs attention')->screenshot('staff-home-390');

            $tops = array_column($this->sections($browser), 'top');
            $sorted = $tops;
            sort($sorted);
            $this->assertCount(4, $tops);
            $this->assertSame($sorted, $tops);
            $this->assertNoSidewaysScroll($browser, 'Home');
            $this->assertAccessible($browser);
        });
    }

    public function test_the_areas_pages(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->resize(1280, 900)->loginAs($this->admin())->visit('/')->clickLink('Areas')->waitForText('What its leads are called')->screenshot('areas-1280');
            $this->assertAccessible($browser);

            $browser->clickLink('Add an area')->waitForText('Areas can\'t be removed yet.')->screenshot('add-area-1280');
            $this->assertAccessible($browser);

            $browser->type('name', 'Garden')->press('Add the area')->waitForText('Added Garden.')->assertRouteIs('calendar.areas.index')->assertSeeIn('.area-table', 'Garden');
        });
    }

    public function test_a_long_area_name_wraps_on_a_phone(): void
    {
        // Its shifts are in Needs attention, so the name shows on Home too.
        Area::query()->update(['lead_name' => str_repeat('L', 40)]);
        Area::where('name', 'Front desk')->firstOrFail()->update(['name' => str_repeat('W', 100)]);

        $this->browse(function (Browser $browser) {
            $browser->resize(390, 844)->loginAs($this->admin())->visit('/calendar/areas')->assertSee('WWWW')->screenshot('areas-long-390');
            $this->assertNoSidewaysScroll($browser, 'Areas');

            $browser->visit('/')->assertSee('WWWW')->screenshot('staff-home-long-390');
            $this->assertNoSidewaysScroll($browser, 'Home');
        });
    }
}
