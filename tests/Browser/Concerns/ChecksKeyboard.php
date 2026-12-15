<?php

namespace Tests\Browser\Concerns;

use Facebook\WebDriver\WebDriverKeys;
use Laravel\Dusk\Browser;

/**
 * Checks a page the way someone using only a keyboard meets it: pressing Tab reaches every link, button and field, and each one shows where the focus is.
 */
trait ChecksKeyboard
{
    /**
     * Presses Tab from the top of the page, with the real Tab key so the browser's own focus styles apply, until every control has had a turn (and a few presses more). Returns "can't reach with Tab: <label>" for each visible, enabled control that never got the focus, and "no focus ring: <label>" for each one that got it with no outline or box shadow to show it. Controls hidden on purpose (not displayed, invisible, inside a closed `<details>`, or hidden from everyone with `aria-hidden` and `tabindex="-1"`) don't count.
     *
     * @return list<string>
     */
    protected function keyboardProblems(Browser $browser): array
    {
        $controls = $browser->driver->executeScript(<<<'JS'
            window.__label = (el) => (el.getAttribute('aria-label') || el.textContent || el.value || el.name || el.id || el.tagName).replace(/\s+/g, ' ').trim().slice(0, 60);
            // A radio group is one stop: Tab reaches one radio and the arrow keys move between them, so only the group's first radio counts.
            window.__controls = () => [...document.querySelectorAll('a[href], button, input:not([type=hidden]), select, textarea, summary, [tabindex]:not([tabindex="-1"])')]
                .filter((el) => !el.disabled && !(el.getAttribute('tabindex') === '-1' && el.closest('[aria-hidden="true"]')) && el.checkVisibility({visibilityProperty: true, checkVisibilityCSS: true}) && !el.closest('details:not([open]) > :not(summary)'))
                .filter((el, i, all) => el.type !== 'radio' || !el.name || all.findIndex((other) => other.type === 'radio' && other.name === el.name && other.form === el.form) === i);
            window.__tabbed = (el) => el.dataset.tabbed || (el.type === 'radio' && el.name && [...document.getElementsByName(el.name)].some((other) => other.dataset.tabbed));
            document.activeElement?.blur();
            window.scrollTo(0, 0);
            // A date or time field takes a press for each part of it (month, day, year), so it counts as three.
            return window.__controls().reduce((presses, el) => presses + (['date', 'time', 'datetime-local', 'month', 'week'].includes(el.type) ? 3 : 1), 0);
            JS);

        $problems = [];

        for ($press = 0; $press < $controls + 5; $press++) {
            $browser->driver->getKeyboard()->sendKeys(WebDriverKeys::TAB);

            $ringless = $browser->driver->executeScript(<<<'JS'
                const el = document.activeElement;
                if (!el || el === document.body) return null;
                el.dataset.tabbed = '1';
                // A date or time field shows the focus by highlighting the part being typed in, inside the field, where the field's own styles can't see it.
                if (['date', 'time', 'datetime-local', 'month', 'week'].includes(el.type)) return null;
                const style = getComputedStyle(el);
                const outline = style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) > 0;
                return outline || style.boxShadow !== 'none' ? null : window.__label(el);
                JS);

            if ($ringless !== null) {
                $problems[] = "no focus ring: {$ringless}";
            }
        }

        $unreached = $browser->driver->executeScript(<<<'JS'
            const missed = window.__controls().filter((el) => !window.__tabbed(el)).map(window.__label);
            document.querySelectorAll('[data-tabbed]').forEach((el) => delete el.dataset.tabbed);
            return missed;
            JS);

        foreach ($unreached as $label) {
            $problems[] = "can't reach with Tab: {$label}";
        }

        return array_values(array_unique($problems));
    }
}
