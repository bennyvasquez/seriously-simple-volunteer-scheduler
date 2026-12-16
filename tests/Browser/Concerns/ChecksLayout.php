<?php

namespace Tests\Browser\Concerns;

use Facebook\WebDriver\WebDriverDimension;
use Laravel\Dusk\Browser;

/**
 * Checks that a page still works when it's zoomed in or its text needs more room: nothing scrolls sideways and no text is cut off. Each method returns what it found, so one run can list every problem on every screen.
 */
trait ChecksLayout
{
    /**
     * "scrolls sideways" when the page is wider than the window, and "clipped: <text>" for each box whose content is cut off by `overflow:hidden` (or `clip`). A box that scrolls on its own (`overflow:auto` or `scroll`) is allowed, as WCAG allows for wide tables, and so are form fields, which scroll their own text, text hidden on purpose for screen readers (a box 1 pixel or less), and the calendar grid's shift blocks (see the comment in the script).
     *
     * @return list<string>
     */
    protected function layoutProblems(Browser $browser): array
    {
        return $browser->driver->executeScript(<<<'JS'
            const problems = [];
            const page = document.documentElement;
            const describe = (el) => el.tagName.toLowerCase() + (el.className && typeof el.className === 'string' ? '.' + el.className.trim().split(/\s+/).join('.') : '') + ' "' + el.textContent.replace(/\s+/g, ' ').trim().slice(0, 40) + '"';
            if (page.scrollWidth > page.clientWidth + 1) {
                // The deepest elements that reach past the window's right edge, so the report says what to fix.
                const wide = [...document.body.querySelectorAll('*')].filter((el) => el.getClientRects().length > 0 && el.getBoundingClientRect().right > page.clientWidth + 1);
                const deepest = wide.filter((el) => !wide.some((other) => other !== el && el.contains(other))).slice(0, 3).map(describe);
                problems.push('scrolls sideways' + (deepest.length ? ' (past the edge: ' + deepest.join(', ') + ')' : ''));
            }
            for (const box of document.body.querySelectorAll('*')) {
                // Form fields scroll their own text, so a long value in a narrow field isn't lost.
                if (box.getClientRects().length === 0 || (box.clientWidth <= 1 && box.clientHeight <= 1) || box.matches('input, textarea, select')) continue;
                // Calendar shift blocks on the week and day grids are as tall as their shift, so a short shift or a narrow lane cuts off the end of its text. benny accepted that on 2026-12-14: each block is a link whose spoken name holds the whole shift, its panel shows everything, and large text switches the calendar to the list layout, which is checked like any other screen.
                if (box.closest('.cal-grid .ev')) continue;
                const style = getComputedStyle(box);
                const cuts = (value) => value === 'hidden' || value === 'clip';
                const cutSideways = cuts(style.overflowX) && box.scrollWidth > box.clientWidth + 1;
                const cutDown = cuts(style.overflowY) && box.scrollHeight > box.clientHeight + 1;
                if (cutSideways || cutDown) problems.push('clipped: ' + box.textContent.replace(/\s+/g, ' ').trim().slice(0, 60));
            }
            return problems;
            JS);
    }

    /**
     * The page at 320 pixels wide, which is what 400% zoom looks like on a 1280 pixel window (WCAG 1.4.10, reflow), so it covers 200% too. The window goes back to its old size afterwards. The page isn't reloaded, so a page that came from a form isn't sent again.
     *
     * @return list<string>
     */
    protected function reflowProblems(Browser $browser): array
    {
        $window = $browser->driver->manage()->window();
        $size = $window->getSize();

        $window->setSize(new WebDriverDimension(320, 640));

        try {
            return array_map(fn (string $problem) => "at 320 pixels wide, {$problem}", $this->layoutProblems($browser));
        } finally {
            $window->setSize($size);
        }
    }

    /**
     * The page with the browser's default font size set to 32 pixels instead of 16, the way someone who needs large text sets it in their browser's settings. Text in rem grows; anything that can't make room for it shows up as clipped. The usual size comes back afterwards.
     *
     * @return list<string>
     */
    protected function largeTextProblems(Browser $browser): array
    {
        $this->setDefaultFontSize($browser, 32);

        try {
            return array_map(fn (string $problem) => "with large text, {$problem}", $this->layoutProblems($browser));
        } finally {
            $this->setDefaultFontSize($browser, 16);
        }
    }

    /** Chromium's own setting, through the Chrome DevTools Protocol, which the Selenium container passes on. */
    private function setDefaultFontSize(Browser $browser, int $pixels): void
    {
        $browser->driver->executeCustomCommand('/session/:sessionId/goog/cdp/execute', 'POST', [
            'cmd' => 'Page.setFontSizes',
            'params' => ['fontSizes' => ['standard' => $pixels, 'fixed' => (int) round($pixels * 13 / 16)]],
        ]);
    }

    /**
     * The page with the extra spacing WCAG 1.4.12 says text must cope with: line height 1.5, paragraphs 2em apart, letters 0.12em and words 0.16em. The spacing is added as a constructed stylesheet, which the page's Content-Security-Policy allows, and taken away afterwards.
     *
     * @return list<string>
     */
    protected function textSpacingProblems(Browser $browser): array
    {
        // A constructed stylesheet, because the page's Content-Security-Policy blocks a <style> element added by a script.
        $browser->driver->executeScript(<<<'JS'
            window.__spacing = new CSSStyleSheet();
            window.__spacing.replaceSync('* { line-height: 1.5 !important; letter-spacing: 0.12em !important; word-spacing: 0.16em !important; } p { margin-bottom: 2em !important; }');
            document.adoptedStyleSheets = [...document.adoptedStyleSheets, window.__spacing];
            JS);

        try {
            return array_map(fn (string $problem) => "with wider text spacing, {$problem}", $this->layoutProblems($browser));
        } finally {
            $browser->driver->executeScript('document.adoptedStyleSheets = document.adoptedStyleSheets.filter((sheet) => sheet !== window.__spacing);');
        }
    }
}
