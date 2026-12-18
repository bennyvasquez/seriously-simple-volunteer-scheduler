<?php

namespace App\Console\Commands;

use App\Actions\Accounts\SetUpInstall;
use App\Enums\LoginLinkPurpose;
use App\Models\Organization;
use App\Notifications\InvitationNotification;
use App\Rules\NoWebAddress;
use App\Support\EmailAddress;
use App\Support\PersonName;
use DateTimeZone;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

class SetupCommand extends Command
{
    protected $signature = 'ssvs:setup
        {--organization= : The organization\'s name}
        {--timezone= : The organization\'s time zone, for example America/Detroit}
        {--admin-name= : The first admin\'s name, as volunteers will see it}
        {--admin-email= : The first admin\'s email address}';

    protected $description = 'Set up this install: the organization and its first admin';

    public function handle(SetUpInstall $setUpInstall): int
    {
        if (Organization::query()->exists()) {
            $this->error(SetUpInstall::ALREADY);

            return self::FAILURE;
        }

        $answers = [
            'organization' => $this->option('organization') ?? $this->ask('What is the organization called?'),
            'timezone' => $this->option('timezone') ?? $this->anticipate('Which time zone is it in? (for example America/Detroit)', DateTimeZone::listIdentifiers()),
            'admin_name' => (string) ($this->option('admin-name') ?? $this->ask('Your name, as volunteers will see it')),
            'admin_email' => EmailAddress::normalize((string) ($this->option('admin-email') ?? $this->ask('Your email address'))),
        ];

        $validator = Validator::make($answers, [
            'organization' => ['required', 'string', 'max:255', new NoWebAddress],
            'timezone' => ['required', Rule::in(DateTimeZone::listIdentifiers())],
            'admin_name' => ['required', 'string', 'max:255', fn ($attribute, $value, $fail) => ($problem = PersonName::problem((string) $value)) !== null ? $fail($problem) : (PersonName::clean((string) $value) === '' ? $fail('Enter your name.') : null)],
            'admin_email' => ['required', 'email', 'max:255', fn ($attribute, $value, $fail) => EmailAddress::isPlain($value) ? null : $fail(EmailAddress::REFUSAL)],
        ], [
            'timezone.in' => 'That isn\'t a time zone this server knows. Use a name like America/Detroit.',
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        // The name was validated as typed (cleaning would hide control characters); it's stored cleaned.
        $answers['admin_name'] = PersonName::clean($answers['admin_name']);

        try {
            [$admin, $url] = $setUpInstall->handle($answers);
        } catch (DomainException|UniqueConstraintViolationException) {
            // Another run finished first.
            $this->error(SetUpInstall::ALREADY);

            return self::FAILURE;
        }

        try {
            $admin->notify(new InvitationNotification($url));
        } catch (Throwable) {
            $this->warn('The invitation email couldn\'t be sent. That\'s fine: use the link below.');
        }

        $this->info("{$answers['organization']} is set up.");
        $this->line('Open this link to finish setting up your admin account. It works once, for '.LoginLinkPurpose::Invitation->lifetimeInWords().':');
        $this->line($url);

        return self::SUCCESS;
    }
}
