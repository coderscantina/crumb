<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Services\Auth\AuthorizationService;

/**
 * Suspending TCF is the operator's duty to IAB for every team of the
 * install: `tcf.suspend`, which no role grants and only is_root holds.
 */
class TcfSuspensionPolicy
{
    public function __construct(
        private readonly AuthorizationService $authorization,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->can($user, 'tcf.suspend');
    }

    public function create(User $user): bool
    {
        return $this->authorization->can($user, 'tcf.suspend');
    }

    public function update(User $user): bool
    {
        return $this->authorization->can($user, 'tcf.suspend');
    }
}
