<?php

namespace App\Notifications;

use App\Models\Shift;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

/** Tells the person who released a shift who claimed it (wireframe 46). When someone claims a slot and covers several of their dates at once, merge() folds them into one email listing the dates. Each person covering gets their own email, and each email lists the released shifts that still need someone. */
class ShiftCoveredNotification extends Notification
{
    public string $area;

    public string $date;

    /** @var list<string> "Thursday, October 22" for each shift, the first one included. */
    public array $dates;

    /** @var list<array{text: string, url: string}> The releaser's other shifts that still need someone, filled in by CoverFill::sendEach(). */
    public array $stillWaiting = [];

    public function __construct(Shift $shift, public string $takerFirstName)
    {
        $this->area = $shift->area->name;
        $this->date = $shift->local_date->format('l, F j');
        $this->dates = [$this->date];
    }

    /** Adds another covered shift to this email, so the releaser gets one listing both. */
    public function merge(self $other): self
    {
        $this->dates = array_merge($this->dates, $other->dates);

        return $this;
    }

    /** @param  Collection<int, Shift>  $shifts  The releaser's other released shifts that still need someone, with their areas loaded. */
    public function stillWaiting(Collection $shifts): self
    {
        $this->stillWaiting = $shifts->map(fn (Shift $shift) => ['text' => data_get($shift, 'area.name').', '.TimeZoneText::afterOnly($shift->whenText(), $shifts->count()), 'url' => route('shifts.take', $shift)])->values()->all();

        return $this;
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $count = count($this->dates);
        $vars = ['taker' => $this->takerFirstName, 'count' => $count, 'area' => $this->area, 'date' => $this->date];

        $mail = (new MailMessage)
            ->subject(EmailText::choice('shift_covered.subject', $count, $vars))
            ->greeting(EmailText::line('shift_covered.greeting', ['first_name' => $notifiable->firstName()]))
            ->line(EmailText::choice('shift_covered.body', $count, $vars));

        if ($count > 1) {
            foreach ($this->dates as $date) {
                $mail->line($date);
            }
        }

        if ($this->stillWaiting !== []) {
            $mail->line(EmailText::choice('shift_covered.still_waiting', count($this->stillWaiting)));

            foreach ($this->stillWaiting as $shift) {
                $mail->line(EmailText::line('shift_covered.shift_link', ['shift_link' => EmailText::link($shift['text'], $shift['url'])]));
            }

            if (count($this->stillWaiting) > 1) {
                $mail->line(TimeZoneText::allTimes('shift_covered'));
            }
        }

        return $mail;
    }
}
