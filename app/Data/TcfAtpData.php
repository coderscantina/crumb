<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One of Google's ad tech providers a project can pick for Additional Consent. */
#[TypeScript]
final class TcfAtpData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public string $privacyUrl,
    ) {}
}
