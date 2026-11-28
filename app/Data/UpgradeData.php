<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\Role;
use App\Models\User;
use App\Support\InstallState;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * New code on an install whose database is still on the old version: the
 * admin shows the update step instead of the app until an owner runs it.
 */
#[TypeScript]
final class UpgradeData extends Data
{
    public function __construct(
        public string $from,
        public string $to,
        /** Owners and root run it; everyone else waits for them. */
        public bool $canRun,
    ) {}

    public static function pendingFor(User $user): ?self
    {
        $from = app(InstallState::class)->pendingUpgradeFrom();

        return $from === null ? null : new self($from, (string) config('app.version'), self::mayRun($user));
    }

    public static function mayRun(User $user): bool
    {
        return $user->is_root || $user->hasRole(Role::OWNER);
    }
}
