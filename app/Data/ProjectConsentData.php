<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One project's consent records of a period: how many, how many accepted or
 * rejected everything, the same for the period before, and the records over
 * the period in at most thirty steps, oldest first.
 */
#[TypeScript]
final class ProjectConsentData extends Data
{
    /**
     * @param  array<int, int>  $trend
     */
    public function __construct(
        public string $projectId,
        public string $projectName,
        public string $clientName,
        public int $records,
        public int $accepted,
        public int $rejected,
        public int $previousRecords,
        public int $previousRejected,
        public array $trend,
    ) {}
}
