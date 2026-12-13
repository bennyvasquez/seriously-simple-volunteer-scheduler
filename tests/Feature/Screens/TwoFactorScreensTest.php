<?php

namespace Tests\Feature\Screens;

use App\Actions\Accounts\IssueLoginLink;
use App\Enums\LoginLinkPurpose;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithTwoFactor;
use Tests\TestCase;

class TwoFactorScreensTest extends TestCase
{
    use InteractsWithTwoFactor;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    private function leadWithTwoFactor(array $attributes = []): User
    {
        $lead = User::factory()->create(['email' => 'lead@example.org', 'password' => Hash::make('correct horse battery')] + $attributes);
        $this->enableTwoFactor($lead);

        return $lead;
    }

    private function signInTokenFor(User $user): string
    {
        return basename(parse_url(app(IssueLoginLink::class)->handle($user, LoginLinkPurpose::SignIn), PHP_URL_PATH));
    }

    public function test_after_a_password_login_the_email_option_is_offered(): void
    {
        $lead = $this->leadWithTwoFactor();
        $this->post('/login', ['email' => $lead->email, 'password' => 'correct horse battery']);

        $this->get(route('two-factor.login'))->assertOk()->assertSee('Enter your code')->assertSee('Email me a code instead');
    }

    public function test_the_code_screen_explains_two_factor_authentication(): void
    {
        $lead = $this->leadWithTwoFactor();
        $this->post('/login', ['email' => $lead->email, 'password' => 'correct horse battery']);

        $this->get(route('two-factor.login'))->assertSee('This is two-factor authentication: a second check after your password or emailed link.');
    }

    public function test_the_email_option_is_hidden_after_a_link_login(): void
    {
        $lead = $this->leadWithTwoFactor();
        $this->post(route('login-link.consume', $this->signInTokenFor($lead)));

        $this->get(route('two-factor.login'))->assertOk()->assertDontSee('Email me a code instead');
    }

    public function test_after_an_email_reset_the_challenge_explains_why(): void
    {
        $lead = $this->leadWithTwoFactor(['password_reset_at' => now()]);
        $this->post('/login', ['email' => $lead->email, 'password' => 'correct horse battery']);

        $this->get(route('two-factor.login'))->assertSee('Use your app or a recovery code this time')->assertDontSee('Email me a code instead');
    }

    public function test_the_recovery_form_works_without_javascript(): void
    {
        $lead = $this->leadWithTwoFactor();
        $this->post('/login', ['email' => $lead->email, 'password' => 'correct horse battery']);

        $this->get(route('two-factor.login', ['recovery' => 1]))->assertSee('name="recovery_code"', false)->assertSee('Each code works once.');
    }

    public function test_a_blocked_emailed_code_lands_on_the_screen_not_an_error(): void
    {
        $lead = $this->leadWithTwoFactor();
        $this->post(route('login-link.consume', $this->signInTokenFor($lead)));

        $this->post(route('two-factor.email.send'))->assertRedirect(route('two-factor.login'))->assertSessionHasErrors('email_code');
        $this->followingRedirects()->post(route('two-factor.email.send'))->assertSee('can\'t be used after signing in with an email link');
    }

    public function test_asking_for_an_emailed_code_shows_the_email_screen(): void
    {
        $lead = $this->leadWithTwoFactor();
        $this->post('/login', ['email' => $lead->email, 'password' => 'correct horse battery']);

        $this->followingRedirects()->from(route('two-factor.login'))->post(route('two-factor.email.send'))
            ->assertSee('Check your email for a code')->assertSee('lead@example.org')->assertSee('Send a new code');
    }

    public function test_a_wrong_emailed_code_keeps_the_email_screen(): void
    {
        $lead = $this->leadWithTwoFactor();
        $this->post('/login', ['email' => $lead->email, 'password' => 'correct horse battery']);
        $this->from(route('two-factor.login'))->post(route('two-factor.email.send'));

        $this->followingRedirects()->from(route('two-factor.login'))->post(route('two-factor.email.verify'), ['code' => '000000'])
            ->assertSee('Check your email for a code')->assertSee('That code didn\'t match');
    }

    public function test_a_wrong_recovery_code_keeps_the_recovery_screen(): void
    {
        $lead = $this->leadWithTwoFactor();
        $this->post('/login', ['email' => $lead->email, 'password' => 'correct horse battery']);

        $this->followingRedirects()->from(route('two-factor.login', ['recovery' => 1]))->post(route('two-factor.login.store'), ['recovery_code' => 'nope'])
            ->assertSee('name="recovery_code"', false)->assertSee('That recovery code didn\'t work. Check it and try again, or use a different one.');
    }

    public function test_logging_in_again_after_asking_for_an_emailed_code_shows_the_app_screen(): void
    {
        $lead = $this->leadWithTwoFactor();
        $this->post('/login', ['email' => $lead->email, 'password' => 'correct horse battery']);
        $this->from(route('two-factor.login'))->post(route('two-factor.email.send'));

        // They abandon that login and start again within the code's 10 minutes. The code is still waiting, but this login didn't ask for it.
        $this->post('/login', ['email' => $lead->email, 'password' => 'correct horse battery']);

        $this->get(route('two-factor.login'))->assertSee('Enter your code')->assertDontSee('Check your email for a code')->assertSee('Email me a code instead');
    }

    public function test_a_new_browser_session_doesnt_open_on_the_email_screen(): void
    {
        $lead = $this->leadWithTwoFactor();
        $this->post('/login', ['email' => $lead->email, 'password' => 'correct horse battery']);
        $this->from(route('two-factor.login'))->post(route('two-factor.email.send'));

        $this->flushSession();
        $this->post('/login', ['email' => $lead->email, 'password' => 'correct horse battery']);

        $this->get(route('two-factor.login'))->assertSee('Enter your code')->assertDontSee('Check your email for a code');
    }

    public function test_the_email_screen_survives_a_refresh_and_confirms_a_new_code(): void
    {
        $lead = $this->leadWithTwoFactor();
        $this->post('/login', ['email' => $lead->email, 'password' => 'correct horse battery']);
        $this->from(route('two-factor.login'))->post(route('two-factor.email.send'));

        $this->get(route('two-factor.login'))->assertSee('Check your email for a code');
        $this->get(route('two-factor.login'))->assertSee('Check your email for a code')->assertSee('name="code"', false);
        $this->get(route('two-factor.login', ['app' => 1]))->assertSee('Enter your code');

        $this->followingRedirects()->from(route('two-factor.login'))->post(route('two-factor.email.send'))
            ->assertSee('We emailed you a 6-digit code. It works for 10 minutes.');
    }

    public function test_the_fields_are_required(): void
    {
        $lead = $this->leadWithTwoFactor();
        $this->post('/login', ['email' => $lead->email, 'password' => 'correct horse battery']);

        $this->get(route('two-factor.login'))->assertSee('name="code" id="code"', false)->assertSee('required', false);
        $this->get(route('two-factor.login', ['recovery' => 1]))->assertSee('required', false);
    }

    public function test_after_a_reset_the_screen_keeps_the_admin_line_and_does_not_repeat_the_reason(): void
    {
        $lead = $this->leadWithTwoFactor(['password_reset_at' => now()]);
        $this->post('/login', ['email' => $lead->email, 'password' => 'correct horse battery']);
        $this->from(route('two-factor.login'))->post(route('two-factor.email.send'));

        $html = $this->get(route('two-factor.login'))->assertSee('Ask an admin to help you get back in.')->getContent();
        $this->assertStringNotContainsString('role="alert"', $html);
    }

    public function test_a_wrong_app_code_after_asking_for_an_emailed_code_stays_on_the_app_screen(): void
    {
        $lead = $this->leadWithTwoFactor();
        $this->post('/login', ['email' => $lead->email, 'password' => 'correct horse battery']);
        $this->from(route('two-factor.login'))->post(route('two-factor.email.send'));

        $this->post(route('two-factor.login.store'), ['code' => '000000'])
            ->assertRedirect(route('two-factor.login', ['app' => 1]))->assertSessionHasErrors('code');
        $this->followingRedirects()->from(route('two-factor.login', ['app' => 1]))->post(route('two-factor.login.store'), ['code' => '000000'])
            ->assertSee('Enter your code')->assertSee('That code didn\'t work. Check your app and try the newest code.')->assertDontSee('Check your email for a code');
    }

    public function test_a_wrong_recovery_code_keeps_the_recovery_mode(): void
    {
        $lead = $this->leadWithTwoFactor();
        $this->post('/login', ['email' => $lead->email, 'password' => 'correct horse battery']);

        $this->post(route('two-factor.login.store'), ['recovery_code' => 'nope'])
            ->assertRedirect(route('two-factor.login', ['recovery' => 1]))->assertSessionHasErrors('recovery_code');
    }

    public function test_an_expired_emailed_code_shows_its_message_as_the_alert_on_the_app_screen(): void
    {
        $lead = $this->leadWithTwoFactor();
        $this->post('/login', ['email' => $lead->email, 'password' => 'correct horse battery']);
        $this->from(route('two-factor.login'))->post(route('two-factor.email.send'));
        $this->travel(11)->minutes();

        $this->followingRedirects()->from(route('two-factor.login'))->post(route('two-factor.email.verify'), ['code' => '123456'])
            ->assertSee('Enter your code')->assertSee('<p role="alert">That code has expired. Ask for a new one.</p>', false)->assertDontSee('id="code-error"', false);
    }

    public function test_a_used_up_emailed_code_shows_its_message_as_the_alert_on_the_app_screen(): void
    {
        $lead = $this->leadWithTwoFactor();
        $this->post('/login', ['email' => $lead->email, 'password' => 'correct horse battery']);
        $this->from(route('two-factor.login'))->post(route('two-factor.email.send'));

        for ($i = 0; $i < 4; $i++) {
            $this->from(route('two-factor.login'))->post(route('two-factor.email.verify'), ['code' => '000000']);
        }

        $this->followingRedirects()->from(route('two-factor.login'))->post(route('two-factor.email.verify'), ['code' => '000000'])
            ->assertSee('Enter your code')->assertSee('<p role="alert">That code didn&#039;t match, and it&#039;s now used up. Ask for a new one.</p>', false);
    }
}
