<?php

namespace Tests\Browser;

use App\Enums\AssignmentType;
use App\Models\Area;
use App\Models\Assignment;
use App\Models\ChangeNotice;
use App\Models\Shift;
use App\Models\User;
use Database\Seeders\ExampleOrganizationSeeder;
use Illuminate\Support\Str;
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

    /** Two of the admin's own shifts in the next two weeks, the first with a time change to answer, so its card has both tags. */
    private function putAdminOnShifts(string $area = 'Front desk'): void
    {
        $admin = $this->admin();
        $shifts = Shift::query()->whereNull('cancelled_at')->whereBetween('starts_at', [now()->addDay(), now()->addDays(13)])
            ->whereRelation('area', 'name', $area)->whereDoesntHave('assignments', fn ($assignments) => $assignments->where('user_id', $admin->id))
            ->orderBy('starts_at')->limit(2)->get();
        $this->assertCount(2, $shifts);

        foreach ($shifts as $shift) {
            Assignment::create(['shift_id' => $shift->id, 'user_id' => $admin->id, 'type' => AssignmentType::Regular]);
        }

        ChangeNotice::create(['batch' => (string) Str::ulid(), 'user_id' => $admin->id, 'shift_id' => $shifts[0]->id, 'changed_by' => null, 'was_starts_at' => $shifts[0]->starts_at->subHour(), 'was_ends_at' => $shifts[0]->ends_at]);
    }

    /**
     * The text of anything on Home that sticks out of the card or panel it's in.
     *
     * @return list<string>
     */
    private function sticksOut(Browser $browser): array
    {
        return $browser->script('return [...document.querySelectorAll("main .card, main .panel")].flatMap((box) => { const edge = box.getBoundingClientRect(); return [...box.querySelectorAll("*")].filter((inner) => inner.getClientRects().length > 0 && (inner.getBoundingClientRect().right > edge.right + 1 || inner.scrollWidth > inner.clientWidth + 1 && getComputedStyle(inner).display !== "inline")).map((inner) => inner.textContent.trim().slice(0, 60)); })')[0];
    }

    public function test_home_on_a_computer(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->resize(1280, 900)->loginAs($this->admin())->visit('/')->assertSee('Needs attention')->assertDontSee('Open shifts you can claim')->screenshot('staff-home-1280');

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

    public function test_shift_cards_hold_their_text_at_every_width(): void
    {
        $this->putAdminOnShifts();

        $this->browse(function (Browser $browser) {
            $browser->loginAs($this->admin());

            foreach ([390, 700, 768, 959, 960, 1024, 1280] as $width) {
                $browser->resize($width, 900)->visit('/')->assertSee('Time changed')->screenshot('staff-home-shifts-'.$width);
                $this->assertSame([], $this->sticksOut($browser), 'Text sticks out of its box at '.$width);
                $this->assertNoSidewaysScroll($browser, 'Home at '.$width);
            }
        });
    }

    public function test_home_is_one_column_on_a_tablet(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->resize(768, 1024)->loginAs($this->admin())->visit('/')->assertSee('Needs attention');

            $sections = $this->sections($browser);
            $this->assertGreaterThan($sections['Your next shifts']['top'], $sections['Manage']['top']);
            $this->assertEqualsWithDelta($sections['Needs attention']['left'], $sections['Manage']['left'], 1);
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

    public function test_a_long_area_name_wraps(): void
    {
        $this->putAdminOnShifts();
        // Its shifts are in Needs attention, so the name shows on Home too.
        Area::query()->update(['lead_name' => str_repeat('L', 40)]);
        Area::where('name', 'Front desk')->firstOrFail()->update(['name' => str_repeat('W', 100)]);

        $this->browse(function (Browser $browser) {
            $browser->resize(390, 844)->loginAs($this->admin())->visit('/calendar/areas')->assertSee('WWWW')->screenshot('areas-long-390');
            $this->assertNoSidewaysScroll($browser, 'Areas');

            $browser->visit('/')->assertSee('WWWW')->screenshot('staff-home-long-390');
            $this->assertNoSidewaysScroll($browser, 'Home');
            $this->assertSame([], $this->sticksOut($browser));

            $browser->resize(1280, 900)->visit('/')->assertSee('WWWW')->screenshot('staff-home-long-1280');
            $this->assertNoSidewaysScroll($browser, 'Home on a computer');
            $this->assertSame([], $this->sticksOut($browser));
        });
    }
}
