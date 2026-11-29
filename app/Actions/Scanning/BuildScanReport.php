<?php

declare(strict_types=1);

namespace App\Actions\Scanning;

use App\Data\FindingData;
use App\Data\ScanReportData;
use App\Data\ScanReportItemData;
use App\Enums\ScanStatus;
use App\Models\Scan;
use Carbon\CarbonInterface;

/**
 * A finished scan as a report: its findings matched against the project's
 * services as they are now, and the findings that appeared or went away
 * since the project's finished scan before it. Runs in the scan's team.
 */
final class BuildScanReport
{
    public function execute(Scan $scan, CarbonInterface $expiresAt): ScanReportData
    {
        $scan->loadMissing(['project.client', 'findings']);
        $matcher = FindingMatcher::for($scan->project);
        $findings = FindingData::ofScan($scan, $matcher);

        $previous = Scan::query()
            ->where('project_id', $scan->project_id)
            ->where('status', ScanStatus::Done)
            ->where('id', '<', $scan->id)
            ->orderByDesc('id')
            ->with('findings')
            ->first();
        $before = $previous === null ? [] : FindingData::ofScan($previous, $matcher);
        $key = fn (FindingData $finding): string => "{$finding->type->value}|{$finding->name}|{$finding->scope}";
        $item = fn (FindingData $finding): ScanReportItemData => new ScanReportItemData($finding->type, $finding->name, $finding->scope, $finding->violation);
        $diff = fn (array $these, array $those): array => array_values(array_map($item, array_filter(
            $these,
            fn (FindingData $finding): bool => ! in_array($key($finding), array_map($key, $those), true),
        )));

        return new ScanReportData(
            scanId: $scan->id,
            projectName: $scan->project->name,
            clientName: $scan->project->client->name,
            domains: $scan->project->domains,
            finishedAt: ($scan->finished_at ?? $scan->created_at)?->toIso8601String() ?? '',
            pages: $scan->pages,
            findings: $findings,
            violations: count(array_filter($findings, fn (FindingData $finding): bool => $finding->violation)),
            errors: $scan->errors,
            previousFinishedAt: $previous?->finished_at?->toIso8601String(),
            previousViolations: $previous === null ? null : count(array_filter($before, fn (FindingData $finding): bool => $finding->violation)),
            appeared: $previous === null ? [] : $diff($findings, $before),
            gone: $diff($before, $findings),
            expiresAt: $expiresAt->toIso8601String(),
        );
    }
}
