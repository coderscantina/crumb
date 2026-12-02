<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One finished scan as a report a client can read without signing in: the
 * project, when it ran, the pages it was asked to cover and how many each
 * pass observed, its findings matched against the services as they are now,
 * and what changed since the scan before. `complete` is false when a pass
 * missed a page: then no violations means nothing was found where it looked,
 * not that there is nothing. Nothing about the agency's people.
 */
#[TypeScript]
final class ScanReportData extends Data
{
    /**
     * @param  array<int, string>  $domains
     * @param  array<int, string>  $pages
     * @param  array<int, FindingData>  $findings
     * @param  array<int, array{url: string|null, pass: string|null, message: string}>  $errors
     * @param  array<int, ScanReportItemData>  $appeared
     * @param  array<int, ScanReportItemData>  $gone
     * @param  array<int, ScanCoverageData>  $coverage
     */
    public function __construct(
        public string $scanId,
        public string $projectName,
        public string $clientName,
        public array $domains,
        public string $finishedAt,
        public array $pages,
        #[DataCollectionOf(FindingData::class)]
        public array $findings,
        public int $violations,
        public array $errors,
        public ?string $previousFinishedAt,
        public ?int $previousViolations,
        #[DataCollectionOf(ScanReportItemData::class)]
        public array $appeared,
        #[DataCollectionOf(ScanReportItemData::class)]
        public array $gone,
        public string $expiresAt,
        #[DataCollectionOf(ScanCoverageData::class)]
        public array $coverage,
        public bool $complete,
    ) {}
}
