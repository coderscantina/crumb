<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * `branding.manage` (owners and admins) to read and change a team's branding.
 * Everyone in the team sees the result through `auth/me`, not through this.
 */
class BrandingPolicy extends ResourcePolicy
{
    protected string $resource = 'branding';
}
