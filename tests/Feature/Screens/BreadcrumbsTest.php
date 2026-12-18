<?php

namespace Tests\Feature\Screens;

use App\Actions\Accounts\GrantRole;
use App\Enums\Role;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTwoFactor;
use Tests\TestCase;

/**
 * Pages people reach from Home start their breadcrumb with Home, not Calendar (#60).
 */
class BreadcrumbsTest extends TestCase
{
    use InteractsWithTwoFactor, RefreshDatabase;

    public function test_pages_reached_from_home_start_with_home(): void
    {
        Organization::factory()->create(['name' => 'Example Makerspace', 'timezone' => 'America/Detroit']);
        $admin = User::factory()->create(['name' => 'Ari Admin']);
        app(GrantRole::class)->handle(null, $admin, Role::Admin, null);
        $this->enableTwoFactor($admin);

        $pages = [
            route('people.index'),
            route('change-log.index'),
            route('emails.index'),
            route('emails.edit', 'cover_request'),
        ];

        foreach ($pages as $page) {
            $this->actingAs($admin)->get($page)->assertOk()
                ->assertSee('<nav aria-label="Breadcrumb" class="muted"><a href="'.route('home').'">Home</a> / ', false)
                ->assertDontSee('>Calendar</a> /', false);
        }
    }
}
