<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The first answers one experiment variant got: how many, how many accepted
 * or rejected every category, how many chose per category (custom), and the
 * accepts and rejects per category.
 */
#[TypeScript]
final class VariantStatData extends Data
{
    /**
     * @param  array<int, CategoryStatData>  $categories
     */
    public function __construct(
        #[LiteralTypeScriptType("'a' | 'b'")]
        public string $variant,
        public int $answers,
        public int $acceptedAll,
        public int $rejectedAll,
        public int $custom,
        #[DataCollectionOf(CategoryStatData::class)]
        public array $categories,
    ) {}
}
