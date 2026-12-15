<?php

namespace Tests\Browser;

use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\ChecksKeyboard;
use Tests\Browser\Concerns\ChecksLayout;
use Tests\DuskTestCase;

/**
 * The page checks EveryScreenAccessibilityTest runs, tried on tiny pages built to pass or fail, so a check that quietly stops finding anything fails here.
 */
class PageChecksTest extends DuskTestCase
{
    use ChecksKeyboard, ChecksLayout;

    /** These pages are built in the test, so the example organization isn't needed. */
    protected bool $seed = false;

    public function test_a_page_that_fits_has_no_layout_problems(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser, '<h1>Front desk</h1><p>Two people needed on Tuesdays.</p>');

            $this->assertSame([], $this->reflowProblems($browser));
            $this->assertSame([], $this->textSpacingProblems($browser));
        });
    }

    public function test_a_wide_page_scrolls_sideways(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser, '<div style="width:600px">Front desk</div>');

            $this->assertContains('at 320 pixels wide, scrolls sideways', $this->reflowProblems($browser));
        });
    }

    public function test_reflow_is_checked_at_320_pixels(): void
    {
        $this->browse(function (Browser $browser) {
            // Wider than 320 by a little, so a browser that can't get that narrow passes it.
            $this->open($browser, '<div style="width:330px">Front desk</div>');

            $this->assertContains('at 320 pixels wide, scrolls sideways', $this->reflowProblems($browser));
        });
    }

    public function test_clipped_text_is_found(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser, '<div style="width:40px;overflow:hidden;white-space:nowrap">Front desk volunteers</div>');

            $this->assertContains('at 320 pixels wide, clipped: Front desk volunteers', $this->reflowProblems($browser));
        });
    }

    public function test_a_wide_table_in_a_scrolling_box_is_allowed(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser, '<div style="overflow-x:auto"><table style="width:900px"><tr><td>Front desk</td><td>Woodshop</td></tr></table></div>');

            $this->assertSame([], $this->reflowProblems($browser));
        });
    }

    public function test_hidden_text_for_screen_readers_is_allowed(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser, '<p>Front desk <span style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap">two people needed on Tuesdays</span></p>');

            $this->assertSame([], $this->reflowProblems($browser));
        });
    }

    public function test_text_spacing_finds_a_fixed_height_box(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser, '<div style="width:280px;height:40px;overflow:hidden;font-size:14px;line-height:1.2">Front desk<br>Woodshop</div>');

            $this->assertSame([], $this->reflowProblems($browser));
            $this->assertContains('with wider text spacing, clipped: Front deskWoodshop', $this->textSpacingProblems($browser));
        });
    }

    public function test_large_text_scales_rem_text(): void
    {
        $this->browse(function (Browser $browser) {
            // Two lines of 1rem text fit in 40 pixels at the usual 16px, and don't at 32px.
            $this->open($browser, '<div style="width:280px;height:40px;overflow:hidden;font-size:1rem;line-height:1.2">Front desk<br>Woodshop</div>');

            $this->assertSame([], $this->reflowProblems($browser));
            $this->assertContains('with large text, clipped: Front deskWoodshop', $this->largeTextProblems($browser));

            // The usual size is back afterwards.
            $this->assertSame([], $this->reflowProblems($browser));
        });
    }

    public function test_every_control_reached_with_a_ring(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser, '<a href="#top">Home</a> <button type="button">Claim this shift</button> <label for="note">Note</label><input id="note"> <details><summary>More</summary><button type="button">Inside</button></details>');

            $this->assertSame([], $this->keyboardProblems($browser));
        });
    }

    public function test_a_control_left_out_of_the_tab_order(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser, '<button type="button">Claim this shift</button> <button type="button" tabindex="-1">Hidden button</button>');

            $this->assertContains("can't reach with Tab: Hidden button", $this->keyboardProblems($browser));
        });
    }

    public function test_a_control_without_a_focus_ring(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser, '<button type="button">Claim this shift</button> <button type="button" style="outline:none">No ring</button>');

            $this->assertSame(['no focus ring: No ring'], $this->keyboardProblems($browser));
        });
    }

    public function test_controls_hidden_on_purpose_are_skipped(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser, '<button type="button">Claim this shift</button> <button type="button" style="display:none">Gone</button> <button type="button" style="visibility:hidden">Invisible</button> <button type="button" disabled>Disabled</button>');

            $this->assertSame([], $this->keyboardProblems($browser));
        });
    }

    /** Opens a page made of this body, with no stylesheet but the inline styles in it. */
    private function open(Browser $browser, string $body): void
    {
        $browser->resize(1280, 900);
        $browser->driver->navigate()->to('data:text/html;charset=utf-8,'.rawurlencode('<!DOCTYPE html><html lang="en"><head><meta name="viewport" content="width=device-width, initial-scale=1"><title>Fixture</title></head><body style="margin:8px">'.$body.'</body></html>'));
    }
}
