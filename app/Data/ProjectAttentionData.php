<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A project that needs someone, with its reasons, most urgent first. */
#[TypeScript]
final class ProjectAttentionData extends Data
{
    /**
     * @param  array<int, AttentionIssueData>  $issues
     */
    public function __construct(
        public string $projectId,
        public string $projectName,
        public string $clientName,
        #[DataCollectionOf(AttentionIssueData::class)]
        public array $issues,
    ) {}
}
