<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A category in a banner experiment's results: whether the opt-in rates of
 * the two variants differ at 95 %, null while a variant has fewer answers
 * than the minimum. `name` is set for custom categories only.
 */
#[TypeScript]
final class ExperimentCategoryData extends Data
{
    public function __construct(
        public string $key,
        public ?string $name,
        public ?bool $significant,
    ) {}
}
