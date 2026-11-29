<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ExperimentStatus;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A banner experiment's results over its whole run, per variant. Counts are
 * first answers: visitors who left without choosing are not known, so there
 * is no shown count. `acceptAll` and `categories` (by key) say whether the
 * difference between the variants' rates is significant at 95 % in a
 * two-proportion z-test; null while a variant has fewer than `minimum`
 * answers.
 */
#[TypeScript]
final class ExperimentStatsData extends Data
{
    /**
     * @param  array<int, VariantStatData>  $variants  a, then b
     * @param  array<string, bool|null>  $categories
     */
    public function __construct(
        public string $id,
        public ExperimentStatus $status,
        public int $split,
        public ?string $startedAt,
        public ?string $stoppedAt,
        public int $minimum,
        #[DataCollectionOf(VariantStatData::class)]
        public array $variants,
        public ?bool $acceptAll,
        #[LiteralTypeScriptType('Record<string, boolean | null>')]
        public array $categories,
    ) {}
}
