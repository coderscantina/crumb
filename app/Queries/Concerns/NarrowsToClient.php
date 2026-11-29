<?php

declare(strict_types=1);

namespace App\Queries\Concerns;

use App\Models\User;
use App\Support\CurrentTeam;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * For queries that read every project of the team or one client's: a
 * client's person must name their own client (decision 0003).
 */
trait NarrowsToClient
{
    protected function authorizeClient(Authenticatable $user, ?string $clientId): void
    {
        $own = $user instanceof User ? $user->clientIdIn(app(CurrentTeam::class)->id()) : null;

        if ($own !== null && $clientId !== $own) {
            throw new AuthorizationException;
        }
    }
}
