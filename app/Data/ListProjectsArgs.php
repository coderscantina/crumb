<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The projects of one client, or of every client when null. A client's
 * person always names their own client.
 */
#[TypeScript]
final class ListProjectsArgs extends Data
{
    public function __construct(
        #[Ulid]
        public ?string $clientId = null,
    ) {}
}
