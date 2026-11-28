<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Models\Membership;
use App\Models\User;
use App\Services\Auth\AuthorizationService;
use App\Services\Auth\MembershipGuard;
use Illuminate\Support\Facades\DB;

/**
 * Takes a person out of the current team. Their account stays: it may
 * belong to other teams, and only its owner deletes it.
 */
class RemoveMember
{
    public function __construct(
        private readonly MembershipGuard $guard,
        private readonly AuthorizationService $authorization,
    ) {}

    public function execute(User $user): void
    {
        DB::transaction(function () use ($user) {
            $membership = Membership::query()->where('user_id', $user->id)->lockForUpdate()->firstOrFail();

            $this->guard->ensureNotLastOwner($membership);
            $membership->delete();
        });

        $this->authorization->invalidateUser($user);
    }
}
