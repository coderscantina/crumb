<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * `consent.view` to read a team's consent settings, `consent.manage` (owners
 * and admins) to change how long its records are kept.
 */
class ConsentSettingPolicy extends ResourcePolicy
{
    protected string $resource = 'consent';
}
