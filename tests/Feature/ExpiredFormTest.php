<?php

namespace Tests\Feature;

use App\Actions\Accounts\GrantRole;
use App\Enums\Role;
use App\Models\Area;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\InteractsWithTwoFactor;
use Tests\TestCase;

/**
 * A form posted after its page sat open past the session: the feature test kernel skips CSRF checks, so these hand the exception handler a stale post directly.
 */
class ExpiredFormTest extends TestCase
{
    use InteractsWithTwoFactor, RefreshDatabase;

    private const MESSAGE = 'This page was open too long, so nothing was saved. Please try again.';

    private function render(string $method, string $uri): TestResponse
    {
        $request = Request::create($uri, $method, ['email' => 'someone@example.org']);
        $request->setLaravelSession($this->app['session.store']);

        // The same exception Laravel's token check ends up with: prepareException turns the mismatch into a 419.
        $response = $this->app->make(ExceptionHandler::class)->render($request, new HttpException(419, 'CSRF token mismatch.', new TokenMismatchException('CSRF token mismatch.')));

        return new TestResponse($response, $request);
    }

    public function test_a_stale_take_form_goes_back_to_its_page_with_the_message(): void
    {
        $response = $this->render('POST', '/shifts/42/take');

        $response->assertRedirect('/shifts/42/take');
        $this->assertSame(self::MESSAGE, $response->getSession()->get('expired'));
    }

    public function test_a_stale_login_form_goes_back_to_login_without_the_typed_email(): void
    {
        $response = $this->render('POST', '/login');

        $response->assertRedirect('/login');
        $session = $response->getSession()->all();
        $this->assertSame(self::MESSAGE, $session['expired']);
        $this->assertArrayNotHasKey('_old_input', $session);
        $this->assertArrayNotHasKey('errors', $session);
        $this->assertStringNotContainsString('someone@example.org', json_encode($session));
    }

    public function test_a_stale_logout_keeps_the_419_page(): void
    {
        $this->render('POST', '/logout')->assertStatus(419);
    }

    public function test_a_stale_post_with_no_page_at_its_address_keeps_the_419_page(): void
    {
        $this->render('POST', '/no-such-page')->assertStatus(419);
    }

    public function test_the_redirect_ignores_the_referer(): void
    {
        $request = Request::create('/shifts/42/take', 'POST');
        $request->headers->set('referer', 'https://evil.example.com/phish');
        $request->setLaravelSession($this->app['session.store']);

        $response = $this->app->make(ExceptionHandler::class)->render($request, new HttpException(419, '', new TokenMismatchException));

        $this->assertSame('/shifts/42/take', parse_url($response->headers->get('Location'), PHP_URL_PATH));
        $this->assertStringNotContainsString('evil.example.com', $response->headers->get('Location'));
    }

    public function test_the_login_page_shows_the_message_once_without_an_email(): void
    {
        $page = $this->withSession(['expired' => self::MESSAGE])->get('/login')->assertOk()->assertDontSee('someone@example.org');

        $this->assertSame(1, substr_count($page->getContent(), self::MESSAGE));
    }

    /** The pages the #33 review found with no status line of their own: the layout shows the message on every page, once. */
    #[DataProvider('pagesWithoutTheirOwnStatusLine')]
    public function test_the_message_shows_on_a_page_with_no_status_line_of_its_own(string $who, string $path): void
    {
        Organization::factory()->create();
        Area::factory()->create();

        if ($who === 'coordinator') {
            $user = User::factory()->create();
            app(GrantRole::class)->handle(null, $user, Role::Coordinator);
            $this->enableTwoFactor($user);
            $this->actingAs($user);
        } elseif ($who === 'new coordinator') {
            $user = User::factory()->create();
            app(GrantRole::class)->handle(null, $user, Role::Coordinator);
            $this->actingAs($user);
        }

        $page = $this->withSession(['expired' => self::MESSAGE])->get($path)->assertOk();

        $this->assertSame(1, substr_count($page->getContent(), self::MESSAGE), "{$path} should show the message once.");
        $page->assertSee('<p role="status" class="expired">', false);
    }

    /** @return array<string, array{string, string}> */
    public static function pagesWithoutTheirOwnStatusLine(): array
    {
        return [
            'calendar add panel' => ['coordinator', '/calendar/add'],
            'slot form' => ['coordinator', '/calendar/slots/create'],
            'invite' => ['coordinator', '/people/invite'],
            'account security setup' => ['new coordinator', '/account/security'],
            'forgot password' => ['guest', '/forgot-password'],
        ];
    }

    public function test_a_post_with_no_session_goes_to_login_with_the_message(): void
    {
        $this->post('/shifts/42/take', ['email' => 'someone@example.org'])
            ->assertRedirect('/login')
            ->assertSessionHas('expired', self::MESSAGE)
            ->assertSessionMissing('_old_input');
    }

    public function test_a_plain_visit_with_no_session_goes_to_login_without_the_message(): void
    {
        $this->get('/shifts/42/take')->assertRedirect('/login')->assertSessionMissing('expired');
    }

    public function test_a_guest_posting_to_log_out_gets_no_expired_message(): void
    {
        $this->post('/logout')->assertSessionMissing('expired');
    }

    public function test_a_guest_posting_to_the_forgot_password_button_gets_no_expired_message(): void
    {
        $this->post('/account/forgot-password')->assertSessionMissing('expired');
    }

    public function test_the_callback_is_registered_for_a_real_token_mismatch(): void
    {
        // Laravel skips the token check when the environment is testing, so look like production for this one request.
        $this->app['env'] = 'production';

        $this->post('/login', ['email' => 'someone@example.org'], ['Sec-Fetch-Site' => 'none'])
            ->assertRedirect('/login')
            ->assertSessionHas('expired', self::MESSAGE)
            ->assertSessionMissing('_old_input');
    }
}
