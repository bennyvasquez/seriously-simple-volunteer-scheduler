<?php

namespace Tests\Feature\Screens;

use Carbon\CarbonImmutable;
use Database\Seeders\ExampleOrganizationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Browser\Screens\ScreenCatalog;
use Tests\TestCase;

/**
 * Every page someone can open is in tests/Browser/Screens/ScreenCatalog.php, so the browser tests check it for accessibility. A new page with no entry fails here, in the fast suite, before anyone runs the browser tests.
 */
class ScreenCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_page_route_is_catalogued(): void
    {
        $listed = [...$this->screenNames(), ...array_keys(ScreenCatalog::COVERED_BY), ...array_keys(ScreenCatalog::EXEMPT)];

        $missing = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route) => in_array('GET', $route->methods(), true) && $route->getName() !== null)
            ->map(fn (RoutingRoute $route) => $route->getName())
            ->reject(fn (string $name) => in_array($name, $listed, true))
            ->values()
            ->all();

        $this->assertSame([], $missing, "These pages have no entry in ScreenCatalog (add them to screens(), COVERED_BY or EXEMPT):\n".implode("\n", $missing));
    }

    public function test_nothing_is_listed_twice(): void
    {
        $screens = array_unique($this->screenNames());
        $covered = array_keys(ScreenCatalog::COVERED_BY);
        $exempt = array_keys(ScreenCatalog::EXEMPT);

        $this->assertSame([], array_values(array_intersect($screens, $covered)), 'Listed in both screens() and COVERED_BY.');
        $this->assertSame([], array_values(array_intersect($screens, $exempt)), 'Listed in both screens() and EXEMPT.');
        $this->assertSame([], array_values(array_intersect($covered, $exempt)), 'Listed in both COVERED_BY and EXEMPT.');
    }

    public function test_covered_by_methods_exist(): void
    {
        foreach (ScreenCatalog::COVERED_BY as $name => $test) {
            [$class, $method] = explode('::', $test);

            $this->assertTrue(method_exists($class, $method), "{$name} is covered by {$test}, which doesn't exist.");
        }
    }

    public function test_covered_by_methods_run_every_check(): void
    {
        foreach (ScreenCatalog::COVERED_BY as $name => $test) {
            $method = new \ReflectionMethod($test);
            $source = implode('', array_slice(file((string) $method->getFileName()) ?: [], $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));

            $this->assertStringContainsString('$this->assertScreenPasses(', $source, "{$test} covers {$name}, so it has to call assertScreenPasses() on that screen.");
        }
    }

    public function test_exemptions_give_a_reason(): void
    {
        foreach (ScreenCatalog::EXEMPT as $name => $reason) {
            $this->assertNotSame('', trim($reason), "{$name} is exempt with no reason.");
        }
    }

    /**
     * The example organization is dated from the day it's seeded, so a screen can show what it should on a Monday and not on a Wednesday. The browser tests only run on today's date, so this opens every screen on each day of the week, in the afternoon and after the evening shifts start.
     */
    #[DataProvider('timesOfTheWeek')]
    public function test_every_screen_shows_what_it_should_whenever_the_tests_run(string $time): void
    {
        $this->travelTo(CarbonImmutable::parse($time, 'America/Detroit'));
        $this->seed(ExampleOrganizationSeeder::class);

        $wrong = [];

        // Guests go last, because making their links changes the people the other screens show.
        foreach (collect(ScreenCatalog::screens())->sortBy(fn (array $screen) => $screen['as'] === 'guest') as $name => $screen) {
            if ($screen['as'] === 'guest') {
                auth()->logout();
            } else {
                $this->actingAs(ScreenCatalog::person($screen['as']));
            }

            // time() rather than now(), because Laravel's password check reads the real clock.
            $response = $this->withSession(['auth.password_confirmed_at' => time()])->get($screen['url']());
            $text = (string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $response->getContent()), ENT_QUOTES | ENT_HTML5));

            if (! str_contains($text, $screen['sees'])) {
                $wrong[] = "{$name}: doesn't show \"{$screen['sees']}\" (status {$response->getStatusCode()})";
            }
        }

        $this->assertSame([], $wrong, "Seeded at {$time}:\n".implode("\n", $wrong));
    }

    /** @return iterable<string, array{string}> */
    public static function timesOfTheWeek(): iterable
    {
        foreach (range(13, 19) as $day) {
            foreach (['12:00', '18:30'] as $time) {
                $at = "2026-12-{$day} {$time}";
                yield date('l', (int) strtotime($at))." {$time}" => [$at];
            }
        }
    }

    /**
     * Route names from screens(), without the " #note" a variant adds.
     *
     * @return list<string>
     */
    private function screenNames(): array
    {
        return array_map(fn (string $key) => explode(' #', $key)[0], array_keys(ScreenCatalog::screens()));
    }
}
