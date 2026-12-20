<?php

namespace App\Actions\Accounts;

use App\Enums\LoginLinkPurpose;
use App\Enums\Role;
use App\Models\ChangeLogEntry;
use App\Models\Organization;
use App\Models\User;
use App\Support\Deadlocks;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * First-run setup for `ssvs:setup`: creates the organization and its first admin, invited, logged as the system. The answers arrive checked and cleaned. It checks again under a lock that the install isn't set up already, so two runs at once end with one install and a plain refusal for the other run, never a stack trace.
 */
class SetUpInstall
{
    public const ALREADY = 'This install is already set up. Invite more people from the app instead.';

    public function __construct(private GrantRole $grantRole, private IssueLoginLink $issueLoginLink) {}

    /**
     * @param  array{organization: string, timezone: string, admin_name: string, admin_email: string}  $answers
     * @return array{0: User, 1: string} The admin and their invitation link.
     */
    public function handle(array $answers): array
    {
        return DB::transaction(function () use ($answers) {
            if (Organization::query()->lockForUpdate()->exists()) {
                throw new DomainException(self::ALREADY);
            }

            $organization = new Organization(['name' => $answers['organization'], 'timezone' => $answers['timezone']]);
            $organizationChanges = ChangeLogEntry::changesOf($organization);
            $organization->save();
            ChangeLogEntry::record(null, 'organization.created', $organization, changes: $organizationChanges);

            $admin = new User([
                'name' => $answers['admin_name'],
                'email' => $answers['admin_email'],
                'password' => null,
            ]);
            // Issuing the invitation link below is what invites the admin.
            $admin->invited_at = now();
            $adminChanges = ChangeLogEntry::changesOf($admin);
            $admin->save();
            ChangeLogEntry::record(null, 'user.created', $admin, changes: $adminChanges);

            $this->grantRole->handle(null, $admin, Role::Admin);

            return [$admin, $this->issueLoginLink->handle($admin, LoginLinkPurpose::Invitation)];
        }, Deadlocks::RETRIES);
    }
}
