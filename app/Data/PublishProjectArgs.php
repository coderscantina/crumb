<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The arguments `projects.publish` takes. A reason asks every visitor again,
 * also when nothing they were asked about changed (0028).
 */
#[TypeScript]
final class PublishProjectArgs extends Data
{
    public function __construct(
        #[Ulid]
        public string $id,
        #[Max(1000)]
        public ?string $askAgainReason = null,
    ) {}
}
