<?php

namespace Tests\Feature\Screens;

use App\Actions\Accounts\GrantRole;
use App\Enums\Role;
use App\Models\Area;
use App\Models\ChangeLogEntry;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Fortify;
use Tests\Concerns\InteractsWithTwoFactor;
use Tests\TestCase;

class SecuritySetupTest extends TestCase
{
    use InteractsWithTwoFactor;
    use RefreshDatabase;

    private function area(): Area
    {
        return Area::factory()->create();
    }

    private function withRole(Role $role, ?Area $area = null, ?string $password = 'password'): User
    {
        $user = User::factory()->create(['password' => $password === null ? null : bcrypt($password)]);
        app(GrantRole::class)->handle(null, $user, $role, $area);

        return $user;
    }

    private function leadWithUnconfirmedTwoFactor(): User
    {
        $lead = $this->withRole(Role::AreaLead, $this->area());
        app(EnableTwoFactorAuthentication::class)($lead);

        return $lead->fresh();
    }

    private function currentCodeFor(User $user): string
    {
        return $this->currentCode(Fortify::currentEncrypter()->decrypt($user->two_factor_secret));
    }

    public function test_a_new_lead_sees_step_one(): void
    {
        $lead = $this->withRole(Role::AreaLead, $this->area(), password: null);

        $this->actingAs($lead)->get(route('account.security'))->assertOk()->assertSee('Step 1 of 2')->assertSee('As an area lead');
    }

    public function test_step_one_explains_two_factor_authentication(): void
    {
        $this->actingAs($this->withRole(Role::Coordinator, password: null))->get(route('account.security'))
            ->assertSee('Two-factor authentication means you sign in with two things: your password, and a code from an app on your phone.');
    }

    public function test_the_status_line_comes_after_the_heading(): void
    {
        $this->actingAs($this->leadWithUnconfirmedTwoFactor())->withSession(['status' => 'Your password is saved.'])->get(route('account.security'))
            ->assertSeeInOrder(['<h1>Connect an authenticator app</h1>', '<p role="status">Your password is saved.</p>'], false);
    }

    public function test_the_step_one_sentence_names_the_highest_role(): void
    {
        $coordinator = $this->withRole(Role::Coordinator, password: null);
        $this->actingAs($coordinator)->get(route('account.security'))->assertSee('As a coordinator')->assertDontSee('As an area lead');

        $admin = $this->withRole(Role::Admin, password: null);
        app(GrantRole::class)->handle(null, $admin, Role::Coordinator);
        app(GrantRole::class)->handle(null, $admin, Role::AreaLead, $this->area());
        $this->actingAs($admin)->get(route('account.security'))->assertSee('As an admin');
    }

    public function test_saving_the_first_password_goes_straight_to_the_qr_code(): void
    {
        $lead = $this->withRole(Role::AreaLead, $this->area(), password: null);

        $this->actingAs($lead)->followingRedirects()
            ->post(route('account.password.set'), ['password' => 'correct horse battery', 'password_confirmation' => 'correct horse battery'])
            ->assertSee('Step 2 of 2')->assertSee('<svg', false)->assertDontSee('Confirm it\'s you');

        $this->assertNotNull($lead->fresh()->two_factor_secret);
    }

    public function test_the_setup_key_is_shown_in_plain_text(): void
    {
        $lead = $this->leadWithUnconfirmedTwoFactor();
        $key = Fortify::currentEncrypter()->decrypt($lead->two_factor_secret);

        $this->actingAs($lead)->get(route('account.security'))->assertSee($key);
    }

    public function test_confirming_the_app_shows_the_recovery_codes_once(): void
    {
        $lead = $this->leadWithUnconfirmedTwoFactor();

        $this->actingAs($lead)->withSession(['auth.password_confirmed_at' => time()])->from(route('account.security'))->followingRedirects()
            ->post(route('two-factor.confirm'), ['code' => $this->currentCodeFor($lead)])
            ->assertSee('Save your recovery codes')->assertSee($lead->fresh()->recoveryCodes()[0]);

        $this->actingAs($lead->fresh())->get(route('account.security'))->assertRedirect(route('home'));
        $this->assertTrue(ChangeLogEntry::query()->where('action', 'two_factor.enabled')->exists());
    }

    public function test_the_download_link_uses_the_organization_name(): void
    {
        Organization::factory()->create(['name' => 'Example Makerspace']);
        $lead = $this->leadWithUnconfirmedTwoFactor();

        $this->actingAs($lead)->withSession(['auth.password_confirmed_at' => time()])->from(route('account.security'))->followingRedirects()
            ->post(route('two-factor.confirm'), ['code' => $this->currentCodeFor($lead)])
            ->assertSee('download="example-makerspace-recovery-codes.txt"', false)
            ->assertSee('data:text/plain;charset=utf-8,', false)
            ->assertSee('Copy codes');
    }

    public function test_a_wrong_code_stays_on_step_two(): void
    {
        $lead = $this->leadWithUnconfirmedTwoFactor();

        $this->actingAs($lead)->withSession(['auth.password_confirmed_at' => time()])->from(route('account.security'))->followingRedirects()
            ->post(route('two-factor.confirm'), ['code' => '000000'])
            ->assertSee('Step 2 of 2')->assertDontSee('Save your recovery codes');
    }

    public function test_a_lead_with_a_password_but_no_app_gets_a_start_button(): void
    {
        $lead = $this->withRole(Role::AreaLead, $this->area());

        $this->actingAs($lead)->get(route('account.security'))->assertSee('Set up the app');
    }

    public function test_both_setup_steps_have_a_log_out_button(): void
    {
        $button = '<form method="POST" action="'.route('logout').'">';

        $this->actingAs($this->withRole(Role::AreaLead, $this->area(), password: null))->get(route('account.security'))->assertSee('Step 1 of 2')->assertSee($button, false);
        $this->actingAs($this->withRole(Role::AreaLead, $this->area()))->get(route('account.security'))->assertSee('Set up the app')->assertSee($button, false);
        $this->actingAs($this->leadWithUnconfirmedTwoFactor())->get(route('account.security'))->assertSee('Connect the app')->assertSee($button, false);
    }

    public function test_the_setup_key_and_the_recovery_codes_are_not_cached(): void
    {
        $lead = $this->leadWithUnconfirmedTwoFactor();

        $setup = $this->actingAs($lead)->get(route('account.security'))->assertSee('Connect the app');
        $this->assertStringContainsString('no-store', $setup->headers->get('Cache-Control'));

        $this->actingAs($lead)->withSession(['auth.password_confirmed_at' => time()])->from(route('account.security'))
            ->post(route('two-factor.confirm'), ['code' => $this->currentCodeFor($lead)]);
        $codes = $this->actingAs($lead->fresh())->withSession(['status' => 'two-factor-authentication-confirmed'])->get(route('account.security'))
            ->assertSee('Save your recovery codes')->assertSee('<div class="bar-name">Secure your account</div>', false);
        $this->assertStringContainsString('no-store', $codes->headers->get('Cache-Control'));
    }

    public function test_connecting_the_app_clears_a_pending_password_reset(): void
    {
        $lead = $this->leadWithUnconfirmedTwoFactor();
        $lead->forceFill(['password_reset_at' => now()])->save();

        $this->actingAs($lead)->withSession(['auth.password_confirmed_at' => time()])->from(route('account.security'))
            ->post(route('two-factor.confirm'), ['code' => $this->currentCodeFor($lead)]);

        $this->assertNull($lead->fresh()->password_reset_at);
        $this->assertTrue($lead->fresh()->hasEnabledTwoFactorAuthentication());
        $this->assertSame(1, ChangeLogEntry::query()->about($lead)->ofAction('two_factor.enabled')->count());
    }
}
