<?php

namespace Tests\Feature\Emails;

use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\BuildsEmailExamples;
use Tests\TestCase;

/** An email that tells someone to go to a page links to it, and the link works for someone who isn't signed in. */
class EmailLinksTest extends TestCase
{
    use BuildsEmailExamples, RefreshDatabase;

    public function test_emails_link_to_the_pages_they_name(): void
    {
        $examples = $this->emailExamples();
        $shift = fn (string $date) => route('calendar.shift', Shift::query()->whereNull('weekly_slot_id')->whereDate('local_date', $date)->firstOrFail());
        $expected = [
            'put on shift' => ['All my shifts' => route('my-shifts')],
            'shadow signed up, nobody else' => ['All my shifts' => route('my-shifts')],
            'made regular, one shift' => ['All my shifts' => route('my-shifts')],
            'made regular, several shifts' => ['All my shifts' => route('my-shifts')],
            'shift changed, time' => ['All my shifts' => route('my-shifts')],
            'shift restored, one' => ['All my shifts' => route('my-shifts')],
            'shift restored, several' => ['All my shifts' => route('my-shifts')],
            'shift cancelled, with restored' => ['All my shifts' => route('my-shifts')],
            'cleared' => ['Home' => route('home')],
            'moved back, one shift' => ['Home' => route('home')],
            'moved back, shifts and a slot' => ['Home' => route('home')],
            'shifts released, one' => ['Schedule' => route('calendar.week')],
            'shifts released, several' => ['Schedule' => route('calendar.week')],
            'shift taken, cover' => ['Open the shift' => $shift('2026-10-22')],
            'shadow spot back on, one' => ['Open the shift' => $shift('2026-10-22')],
            'shadow spot back on, several' => [
                'Front desk, Thursday, October 22, 6:30 to 9:30pm' => $shift('2026-10-22'),
                'Front desk, Thursday, October 29, 6:30 to 9:30pm' => $shift('2026-10-29'),
            ],
            'password changed' => ['Reset your password' => route('password.request')],
        ];

        foreach ($expected as $label => $links) {
            $html = $this->sentMail(...$examples[$label])['html'];

            foreach ($links as $text => $url) {
                $this->assertMatchesRegularExpression('#<a [^>]*href="'.preg_quote($url, '#').'"[^>]*>\s*'.preg_quote($text, '#').'\s*</a>#', $html, "The \"{$label}\" email should link \"{$text}\" to {$url}.");
            }
        }
    }

    public function test_someone_signed_out_comes_back_to_the_page_the_email_linked_to(): void
    {
        $this->emailExamples();
        $volunteer = User::factory()->cleared()->create(['email' => 'robin@example.org', 'password' => Hash::make('four unrelated words here')]);

        foreach ([route('my-shifts'), route('calendar.week'), route('calendar.shift', Shift::query()->firstOrFail()), route('home')] as $url) {
            Auth::logout();
            $this->flushSession();
            $this->get($url)->assertRedirect(route('login'));
            $this->post('/login', ['email' => $volunteer->email, 'password' => 'four unrelated words here'])->assertRedirect($url);
            $this->get($url)->assertOk();
        }
    }

    public function test_cover_requests_dont_name_who_cant_make_it_unless_they_gave_up_their_slot(): void
    {
        $examples = $this->emailExamples();

        foreach (['cover request, one' => 'This Front desk shift needs to be covered.', 'cover request, still open' => 'Nobody has claimed this Front desk shift yet.'] as $label => $opening) {
            $text = $this->sentMail(...$examples[$label])['text'];
            $this->assertStringContainsString($opening, $text);
            $this->assertStringNotContainsString('Sam', $text, "The \"{$label}\" email names who can't make it.");
        }

        $several = $this->sentMail(...$examples['cover request, several with note'])['text'];
        $this->assertStringContainsString('These Front desk shifts need to be covered.', $several);
        $this->assertStringContainsString('Note from Sam: Sorry', $several);
        $this->assertStringContainsString('Sam is giving up their weekly Thursday Front desk slot.', $this->sentMail(...$examples['cover request, gave up slot'])['text']);
    }
}
