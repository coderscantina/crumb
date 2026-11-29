<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The arguments `projects.reject` takes: the waiting publish, and why if the client says. */
#[TypeScript]
final class RejectPublicationArgs extends Data
{
    public function __construct(
        #[Ulid]
        public string $id,
        #[Max(1000)]
        public ?string $reason = null,
    ) {}
}
