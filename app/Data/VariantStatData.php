<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The first answers one experiment variant got: how many, how many accepted
 * or rejected everything they were asked, how many chose per category
 * (`custom`), and per category key how many answered it and accepted it.
 */
#[TypeScript]
final class VariantStatData extends Data
{
    /**
     * @param  array<string, int>  $answered
     * @param  array<string, int>  $accepted
     */
    public function __construct(
        #[LiteralTypeScriptType("'a' | 'b'")]
        public string $variant,
        public int $answers,
        public int $acceptedAll,
        public int $rejectedAll,
        public int $custom,
        #[LiteralTypeScriptType('Record<string, number>')]
        public array $answered,
        #[LiteralTypeScriptType('Record<string, number>')]
        public array $accepted,
    ) {}
}
