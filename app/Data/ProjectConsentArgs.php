<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\Validation\In;
use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Consent per project over the last `days` days: of one client's projects,
 * or of every project when null. A client's person names their own client.
 * `all` lists every project with records, for the projects list; without it
 * the ten with the most.
 */
#[TypeScript]
final class ProjectConsentArgs extends Data
{
    public function __construct(
        #[Ulid]
        public ?string $clientId = null,
        #[In([7, 30, 90, 365]), LiteralTypeScriptType('7 | 30 | 90 | 365')]
        public int $days = 30,
        public bool $all = false,
    ) {}
}
