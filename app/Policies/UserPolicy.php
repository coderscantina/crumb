<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Role;
use App\Models\User;
use App\Services\Auth\AuthorizationService;
use App\Support\CurrentTeam;

/**
 * Real per-model logic, so this does not extend ResourcePolicy: role changes
 * and removing an owner are owner-only, and nobody manages their own account
 * through here.
 */
class UserPolicy
{
    public function __construct(
        private readonly AuthorizationService $authorization,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->can($user, 'users.view');
    }

    /**
     * Someone's history is visible to them, and to whoever may see the
     * people list of a team they are in.
     */
    public function view(User $user, User $target): bool
    {
        $team = app(CurrentTeam::class)->id();

        return $user->id === $target->id
            || ($this->viewAny($user) && $team !== null && $target->isMemberOf($team));
    }

    public function changeRole(User $user, User $target): bool
    {
        return $user->id !== $target->id
            && ($user->is_root || $user->hasRole(Role::OWNER))
            && $this->authorization->can($user, 'roles.manage');
    }

    /** Only an owner removes an owner, so an admin cannot take a team over. */
    public function delete(User $user, User $target): bool
    {
        return $user->id !== $target->id
            && $this->authorization->can($user, 'users.manage')
            && (! $target->hasRole(Role::OWNER) || $user->is_root || $user->hasRole(Role::OWNER));
    }
}
