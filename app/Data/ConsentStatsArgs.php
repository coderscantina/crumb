<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\Validation\In;
use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A project's consent stats over the last `days` days. */
#[TypeScript]
final class ConsentStatsArgs extends Data
{
    public function __construct(
        #[Ulid]
        public string $projectId,
        #[In([7, 30, 90, 365]), LiteralTypeScriptType('7 | 30 | 90 | 365')]
        public int $days = 30,
    ) {}
}
