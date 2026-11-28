<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\LastOwnerException;
use App\Models\Membership;
use App\Models\Role;
use App\Models\User;

/**
 * The last-owner rule: a team can never lose its last owner, whether by role
 * change, removal or the owner deleting their account. Callers run this
 * inside the transaction that performs the change.
 */
class MembershipGuard
{
    public function ensureNotLastOwner(Membership $membership): void
    {
        $ownerRoleId = Role::query()->where('key', Role::OWNER)->value('id');

        if ($ownerRoleId === null || $membership->role_id !== $ownerRoleId) {
            return;
        }

        $owners = Membership::query()
            ->withoutTeamScope()
            ->where('team_id', $membership->team_id)
            ->where('role_id', $ownerRoleId)
            ->lockForUpdate()
            ->count();

        if ($owners <= 1) {
            throw new LastOwnerException;
        }
    }

    /** Every team the account owns keeps another owner after it is gone. */
    public function ensureNotLastOwnerAnywhere(User $user): void
    {
        foreach ($user->memberships()->get() as $membership) {
            $this->ensureNotLastOwner($membership);
        }
    }
}
