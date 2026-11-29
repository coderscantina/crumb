<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A project's consent records since `since`: how many there are and, per
 * non-necessary category, how many accepted and rejected it. `experiment`
 * is the latest banner experiment that started, over its whole run.
 */
#[TypeScript]
final class ConsentStatsData extends Data
{
    /**
     * @param  array<int, CategoryStatData>  $categories
     */
    public function __construct(
        public int $total,
        public string $since,
        #[DataCollectionOf(CategoryStatData::class)]
        public array $categories,
        public ?ExperimentStatsData $experiment = null,
    ) {}
}
