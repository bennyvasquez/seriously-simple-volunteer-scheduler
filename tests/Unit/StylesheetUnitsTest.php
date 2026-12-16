<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Text sizes are in rem and breakpoints in em, so someone who sets a bigger font size in their browser gets bigger text in SSVS, and the phone layout once the text needs it. Pixels ignore that setting.
 */
class StylesheetUnitsTest extends TestCase
{
    public function test_font_sizes_use_rem(): void
    {
        preg_match_all('/font-size:\s*[0-9.]+px/', $this->stylesheet(), $matches);

        $this->assertSame([], $matches[0], 'These font sizes are in pixels; use rem (pixels divided by 16).');
    }

    public function test_font_shorthands_use_rem(): void
    {
        preg_match_all('/[{;]font:[^;}]*[0-9.]+px/', $this->stylesheet(), $matches);

        $this->assertSame([], $matches[0], 'These font shorthands give a size in pixels; use rem.');
    }

    public function test_line_heights_have_no_pixels(): void
    {
        preg_match_all('/line-height:\s*[0-9.]+px/', $this->stylesheet(), $matches);

        $this->assertSame([], $matches[0], 'These line heights are in pixels, so bigger text draws its lines on top of each other; use a number with no unit (pixels divided by the font size).');
    }

    public function test_breakpoints_use_em(): void
    {
        preg_match_all('/@media[^{]*[0-9.]+px[^{]*/', $this->stylesheet(), $matches);

        $this->assertSame([], $matches[0], 'These breakpoints are in pixels; use em (pixels divided by 16).');
    }

    private function stylesheet(): string
    {
        return (string) file_get_contents(__DIR__.'/../../public/css/app.css');
    }
}
