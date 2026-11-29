<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The experiments of a project that started, newest first, and the results
 * of the one asked for: the latest by default, null before the first one.
 */
#[TypeScript]
final class ProjectExperimentStatsData extends Data
{
    /**
     * @param  array<int, ExperimentRunData>  $experiments
     */
    public function __construct(
        public string $projectId,
        public ?ExperimentStatsData $results,
        #[DataCollectionOf(ExperimentRunData::class)]
        public array $experiments = [],
    ) {}
}
