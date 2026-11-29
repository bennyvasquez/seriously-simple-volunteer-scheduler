<?php

namespace Tests\Browser;

use App\Models\Organization;
use App\Models\User;
use Database\Seeders\ExampleOrganizationSeeder;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * How the calendar lays out when space is tight: the top bar on a phone with a long organization name (#29).
 */
class CalendarLayoutTest extends DuskTestCase
{
    public function test_previous_and_next_stay_on_one_row_on_a_phone_whatever_the_organization_name(): void
    {
        $volunteer = User::where('email', ExampleOrganizationSeeder::VOLUNTEER)->firstOrFail();

        $this->browse(function (Browser $browser) use ($volunteer) {
            $browser->resize(390, 844)->loginAs($volunteer);

            // Where the bar wraps depends on the name's length, so try a spread of them.
            foreach (range(4, 40, 2) as $length) {
                Organization::query()->update(['name' => substr('Northside Community Makerspace Cooperative', 0, $length)]);
                $browser->visit('/calendar')->assertVisible('.cal-bar');

                $tops = $browser->script('return [...document.querySelectorAll(".cal-bar .btn-icon")].map(a => Math.round(a.getBoundingClientRect().top))')[0];
                $this->assertCount(2, $tops);
                $this->assertSame($tops[0], $tops[1], "With a {$length} character name, \"<\" and \">\" are on different rows.");
            }
        });
    }
}
