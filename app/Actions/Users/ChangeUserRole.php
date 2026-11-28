<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Models\Membership;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\AuthorizationService;
use App\Services\Auth\MembershipGuard;
use Illuminate\Support\Facades\DB;

/** Changes a member's role in the current team. */
class ChangeUserRole
{
    public function __construct(
        private readonly MembershipGuard $guard,
        private readonly AuthorizationService $authorization,
    ) {}

    public function execute(User $user, Role $role): User
    {
        DB::transaction(function () use ($user, $role) {
            $membership = Membership::query()->where('user_id', $user->id)->lockForUpdate()->firstOrFail();

            if ($membership->role_id === $role->id) {
                return;
            }

            $this->guard->ensureNotLastOwner($membership);
            $membership->role_id = $role->id;
            $membership->save();
        });

        $this->authorization->invalidateUser($user);
        $user->unsetRelation('role');

        return $user->refresh();
    }
}
