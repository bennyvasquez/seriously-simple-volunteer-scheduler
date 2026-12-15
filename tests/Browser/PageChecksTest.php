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

            $this->assertContains('at 320 pixels wide, scrolls sideways (past the edge: div "Front desk")', $this->reflowProblems($browser));
        });
    }

    public function test_a_long_value_in_a_narrow_field_is_allowed(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser, '<label for="n">Note</label><input id="n" style="width:80px" value="The register key is in the top drawer.">');

            $this->assertSame([], $this->reflowProblems($browser));
        });
    }

    public function test_reflow_is_checked_at_320_pixels(): void
    {
        $this->browse(function (Browser $browser) {
            // Wider than 320 by a little, so a browser that can't get that narrow passes it.
            $this->open($browser, '<div style="width:330px">Front desk</div>');

            $this->assertContains('at 320 pixels wide, scrolls sideways (past the edge: div "Front desk")', $this->reflowProblems($browser));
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

    public function test_calendar_shift_blocks_may_cut_off_their_text(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser, '<div class="cal-grid"><a class="ev" href="#top" style="display:block;width:40px;height:20px;overflow:hidden">5 to 8pm, Front desk, Jamie L., Łucja N.</a></div><div style="width:40px;overflow:hidden;white-space:nowrap">Front desk volunteers</div>');

            $this->assertSame(['at 320 pixels wide, clipped: Front desk volunteers'], $this->reflowProblems($browser));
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

    public function test_text_spacing_works_under_the_content_security_policy(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser, '<div style="width:280px;height:40px;overflow:hidden;font-size:14px;line-height:1.2">Front desk<br>Woodshop</div>', "style-src-elem 'self'; style-src-attr 'unsafe-inline'");

            $this->assertContains('with wider text spacing, clipped: Front deskWoodshop', $this->textSpacingProblems($browser));
        });
    }

    public function test_a_radio_group_is_one_stop(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser, '<fieldset><legend>How often</legend><label><input type="radio" name="how" value="weekly" checked> Every week</label><label><input type="radio" name="how" value="every_other"> Every other week</label></fieldset><button type="button">Claim this shift</button>');

            $this->assertSame([], $this->keyboardProblems($browser));
        });
    }

    public function test_date_fields_dont_use_up_the_presses(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser, '<label for="a">From</label><input type="date" id="a" value="2026-12-29"><label for="b">To</label><input type="date" id="b" value="2026-12-30"><label for="c">Until</label><input type="date" id="c" value="2026-12-31"><button type="button">Release this shift</button><button type="button">Keep it</button>');

            $this->assertSame([], $this->keyboardProblems($browser));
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
            $this->open($browser, '<button type="button">Claim this shift</button> <button type="button" style="display:none">Gone</button> <button type="button" style="visibility:hidden">Invisible</button> <button type="button" disabled>Disabled</button> <button type="submit" tabindex="-1" aria-hidden="true" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Show the preview</button>');

            $this->assertSame([], $this->keyboardProblems($browser));
        });
    }

    /** Opens a page made of this body, with no stylesheet but the inline styles in it, and the Content-Security-Policy given, if any (inline styles in the body are set before it applies). */
    private function open(Browser $browser, string $body, ?string $policy = null): void
    {
        $policy = $policy === null ? '' : '<meta http-equiv="Content-Security-Policy" content="'.$policy.'">';

        $browser->resize(1280, 900);
        $browser->driver->navigate()->to('data:text/html;charset=utf-8,'.rawurlencode('<!DOCTYPE html><html lang="en"><head><meta name="viewport" content="width=device-width, initial-scale=1"><title>Fixture</title>'.$policy.'</head><body style="margin:8px">'.$body.'</body></html>'));
    }
}
