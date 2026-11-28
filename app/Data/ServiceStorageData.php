<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** `$defs/ServiceStorage`: a localStorage or sessionStorage key, or a prefix ending in `*`. */
#[TypeScript]
final class ServiceStorageData extends Data
{
    public function __construct(
        #[LiteralTypeScriptType("'local' | 'session'")]
        public string $type,
        public string $key,
    ) {}
}
