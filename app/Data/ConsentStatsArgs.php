<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\Validation\In;
use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Consent statistics over the last `days` days: of one project, of one
 * client's projects, or of every project of the team when both are null. A
 * client's person names their own client or one of its projects.
 */
#[TypeScript]
final class ConsentStatsArgs extends Data
{
    public function __construct(
        #[Ulid]
        public ?string $projectId = null,
        #[Ulid]
        public ?string $clientId = null,
        #[In([7, 30, 90, 365]), LiteralTypeScriptType('7 | 30 | 90 | 365')]
        public int $days = 30,
    ) {}
}
