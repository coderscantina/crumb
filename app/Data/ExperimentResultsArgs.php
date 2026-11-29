<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The arguments `experiments.results` takes: one experiment of the project, or its latest that started. */
#[TypeScript]
final class ExperimentResultsArgs extends Data
{
    public function __construct(
        #[Ulid]
        public string $projectId,
        #[Ulid]
        public ?string $experimentId = null,
    ) {}
}
