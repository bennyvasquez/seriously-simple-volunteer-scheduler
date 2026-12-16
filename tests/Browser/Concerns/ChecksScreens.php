<?php

namespace Tests\Browser\Concerns;

use Laravel\Dusk\Browser;
use PHPUnit\Framework\Assert;

/**
 * Every automated accessibility check on the page the browser is on: axe's WCAG 2.1 A and AA rules and one h1, nothing cut off at the window's own size, reflow at 320 pixels wide, wider text spacing, the browser's large text setting, and the keyboard. EveryScreenAccessibilityTest runs it on every screen in ScreenCatalog; a screen only reached partway through a flow is listed in ScreenCatalog::COVERED_BY, and the test that reaches it calls assertScreenPasses() there.
 */
trait ChecksScreens
{
    use ChecksAccessibility, ChecksKeyboard, ChecksLayout;

    /**
     * @return list<string>
     */
    protected function screenProblems(Browser $browser): array
    {
        return [
            ...$this->accessibilityProblems($browser),
            ...$this->layoutProblems($browser),
            ...$this->reflowProblems($browser),
            ...$this->textSpacingProblems($browser),
            ...$this->largeTextProblems($browser),
            ...$this->keyboardProblems($browser),
        ];
    }

    protected function assertScreenPasses(Browser $browser): void
    {
        $problems = $this->screenProblems($browser);

        Assert::assertSame([], $problems, "Accessibility problems on {$browser->driver->getCurrentURL()}:\n".implode("\n", $problems));
    }
}
