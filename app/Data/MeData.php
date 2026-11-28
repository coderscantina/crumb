<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\User;
use App\Services\Auth\AuthorizationService;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The authenticated user plus everything the SPA needs to decide what to
 * show: the resolved ability list.
 */
#[TypeScript]
class MeData extends Data
{
    /**
     * @param  array<int, string>  $abilities
     */
    public function __construct(
        public UserData $user,
        public array $abilities,
    ) {}

    public static function fromUser(User $user): self
    {
        return new self(
            user: UserData::fromModel($user),
            abilities: app(AuthorizationService::class)->abilitiesFor($user),
        );
    }
}
