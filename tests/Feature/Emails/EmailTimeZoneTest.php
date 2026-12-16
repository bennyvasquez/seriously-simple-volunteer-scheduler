<?php

namespace Tests\Feature\Emails;

use App\Emails\EmailCatalog;
use App\Emails\EmailPreview;
use App\Models\Organization;
use App\Models\Shift;
use App\Models\User;
use App\Notifications\MovedBackNotification;
use App\Notifications\ShiftCancelledNotification;
use App\Notifications\ShiftCoveredNotification;
use App\Notifications\TimeZoneText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsEmailExamples;
use Tests\TestCase;

class EmailTimeZoneTest extends TestCase
{
    use BuildsEmailExamples;
    use RefreshDatabase;

    private const A_TIME = '/\d(am|pm)\b/';

    public function test_every_email_that_gives_a_time_names_the_time_zone_once_and_no_subject_does(): void
    {
        $withTimes = 0;

        foreach ($this->emailExamples() as $label => [$notification, $user]) {
            $mail = $this->sentMail($notification, $user);
            $givesTime = preg_match(self::A_TIME, $mail['text']) === 1;
            $withTimes += $givesTime ? 1 : 0;

            $this->assertSame($givesTime ? 1 : 0, substr_count($mail['text'], 'Eastern Time'), "{$label}:\n{$mail['text']}");
            $this->assertSame($givesTime ? 1 : 0, substr_count($mail['html'], 'Eastern Time'), "{$label}, the HTML part");
            $this->assertStringNotContainsString('Eastern Time', $mail['subject'], $label);
        }

        $this->assertGreaterThan(40, $withTimes);
    }

    public function test_one_time_has_the_zone_after_it_and_several_share_one_line(): void
    {
        $examples = $this->emailExamples();
        $text = fn (string $label) => $this->sentMail(...$examples[$label])['text'];

        $this->assertStringContainsString('Thursday, October 22, 6:30 to 9:30pm (Eastern Time)', $text('cover request, one'));
        $this->assertStringContainsString('on Thursdays, 6:30 to 9:30pm (Eastern Time), every week', $text('made regular, no shifts'));

        foreach (['cover request, several with note', 'removed from several shifts', 'shifts released, several', 'cover urgent, several', 'shadow left, with note', 'shift cancelled, with restored', 'time changed, one shift', 'no answer yet', 'shift changed, time'] as $label) {
            $this->assertStringContainsString('All times are Eastern Time.', $text($label), $label);
        }
    }

    public function test_lists_that_add_up_across_an_email_share_one_line(): void
    {
        $this->emailExamples();
        $sam = User::query()->where('email', 'sam@example.org')->sole();
        $chris = User::query()->where('email', 'chris@example.org')->sole();
        $shifts = Shift::query()->with('area')->whereNull('weekly_slot_id')->whereDate('local_date', '>=', '2026-10-22')->orderBy('starts_at')->take(2)->get();

        // One shift in each of two lists is two times, so neither carries the zone.
        $movedBack = $this->sentMail(new MovedBackNotification($chris, Organization::current(), 2, $shifts, [], [$shifts[1]->id]), $sam)['text'];
        $this->assertSame(1, substr_count($movedBack, 'All times are Eastern Time.'));
        $this->assertStringNotContainsString('(Eastern Time)', $movedBack);

        $cancelled = $this->sentMail(new ShiftCancelledNotification($shifts->take(1)->values(), 'Building closed', $shifts->skip(1)->values()), $sam)['text'];
        $this->assertStringNotContainsString('(Eastern Time)', $cancelled);

        // The covered email gives dates only, until it lists shifts that still need someone.
        $one = $this->sentMail((new ShiftCoveredNotification($shifts[0], 'Jordan P.'))->stillWaiting($shifts->skip(1)->values()), $sam)['text'];
        $this->assertStringContainsString('6:30 to 9:30pm (Eastern Time)', $one);
        $several = $this->sentMail((new ShiftCoveredNotification($shifts[0], 'Jordan P.'))->stillWaiting($shifts), $sam)['text'];
        $this->assertSame(1, substr_count($several, 'Eastern Time'));
        $this->assertStringContainsString('All times are Eastern Time.', $several);
    }

    public function test_the_name_follows_the_organization_and_falls_back_to_the_identifier(): void
    {
        Organization::factory()->create(['timezone' => 'America/Los_Angeles']);
        $this->assertSame('Pacific Time', TimeZoneText::name());
        $this->assertSame('6 to 9pm (Pacific Time)', TimeZoneText::after('6 to 9pm'));
        $this->assertSame('Eastern Time', TimeZoneText::name('America/Detroit'));
    }

    public function test_the_editors_previews_follow_the_same_rule(): void
    {
        Organization::factory()->create(['timezone' => 'America/Detroit']);

        foreach (EmailCatalog::all() as $email) {
            foreach ($email->versions as $name => $version) {
                $text = collect(EmailPreview::render($email, $name, [])['blocks'])->map(fn (array $block) => strip_tags((string) $block['html']))->implode("\n");
                $named = substr_count($text, 'Eastern Time');

                // A preview leaves out a list that's built in code, so it can name the time zone with no time showing.
                if (preg_match(self::A_TIME, $text) === 1) {
                    $this->assertSame(1, $named, "{$email->title}, {$name}:\n{$text}");
                } else {
                    $this->assertLessThanOrEqual(1, $named, "{$email->title}, {$name}:\n{$text}");
                }
            }
        }
    }
}
