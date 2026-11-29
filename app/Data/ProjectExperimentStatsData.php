<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The results of a project's latest banner experiment that started, null before the first one. */
#[TypeScript]
final class ProjectExperimentStatsData extends Data
{
    public function __construct(
        public string $projectId,
        public ?ExperimentStatsData $results,
    ) {}
}
