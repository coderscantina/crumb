<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** How often visitors accepted and rejected one category. `name` is set for custom categories only. */
#[TypeScript]
final class CategoryStatData extends Data
{
    public function __construct(
        public string $key,
        public ?string $name,
        public int $accepted,
        public int $rejected,
    ) {}
}
