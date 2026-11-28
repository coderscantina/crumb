<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ScannerInstallation;
use App\Models\User;
use App\Services\Auth\AuthorizationService;

/**
 * A scanner installation pulls the scans of every team on the install, so
 * it belongs to the install's operator: `scanners.manage`, which no role
 * grants and only is_root holds.
 */
class ScannerInstallationPolicy
{
    public function __construct(
        private readonly AuthorizationService $authorization,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->can($user, 'scanners.manage');
    }

    public function create(User $user): bool
    {
        return $this->authorization->can($user, 'scanners.manage');
    }

    public function delete(User $user, ScannerInstallation $installation): bool
    {
        return $this->authorization->can($user, 'scanners.manage');
    }
}
