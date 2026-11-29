<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A project's latest banner experiment, null before the first one. */
#[TypeScript]
final class ProjectExperimentData extends Data
{
    public function __construct(
        public string $projectId,
        public ?ExperimentData $experiment,
    ) {}
}
