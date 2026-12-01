<?php

declare(strict_types=1);

namespace App\Actions\Scanning;

use App\Data\FindingData;
use App\Data\ScanCoverageData;
use App\Data\ScanReportData;
use App\Data\ScanReportItemData;
use App\Enums\ScanStatus;
use App\Models\Scan;
use Carbon\CarbonInterface;

/**
 * A finished scan as a report: its findings matched against the project's
 * services as they are now, how many pages each pass observed, and the
 * findings that appeared or went away since the project's finished scan
 * before it. Runs in the scan's team.
 *
 * Only observed loads are compared: a finding went away when every page and
 * pass it was found on before was observed this time, and it appeared when
 * at least one page and pass it is found on now was observed before. A page
 * that failed in either scan changes nothing.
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
        $diff = fn (array $these, array $those, callable $comparable): array => array_values(array_map($item, array_filter(
            $these,
            fn (FindingData $finding): bool => ! in_array($key($finding), array_map($key, $those), true) && $comparable($finding),
        )));
        $observed = self::observed($scan);
        $observedBefore = $previous === null ? [] : self::observed($previous);
        $coverage = array_map(fn (string $pass): ScanCoverageData => new ScanCoverageData(
            pass: $pass,
            observed: count(array_filter($observed, fn (string $load): bool => str_starts_with($load, "{$pass} "))),
            total: count($scan->pages),
        ), Scan::PASSES);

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
            appeared: $previous === null ? [] : $diff($findings, $before, fn (FindingData $finding): bool => array_intersect(self::loads($finding), $observedBefore) !== []),
            gone: $diff($before, $findings, fn (FindingData $finding): bool => array_diff(self::loads($finding), $observed) === []),
            coverage: $coverage,
            complete: array_all($coverage, fn (ScanCoverageData $pass): bool => $pass->observed === $pass->total),
            expiresAt: $expiresAt->toIso8601String(),
        );
    }

    /**
     * The page loads a scan observed, as `<pass> <url>`.
     *
     * @return array<int, string>
     */
    private static function observed(Scan $scan): array
    {
        /** @var array<int, array{url: string, pass: string}> $pages */
        $pages = $scan->result['pages'] ?? [];

        return array_values(array_unique(array_map(fn (array $page): string => "{$page['pass']} {$page['url']}", $pages)));
    }

    /**
     * The page loads a finding was found in, as `<pass> <url>`. A finding
     * keeps its pages across passes, so each of its passes counts each page.
     *
     * @return array<int, string>
     */
    private static function loads(FindingData $finding): array
    {
        $passes = array_keys(array_filter(['no-consent' => $finding->beforeConsent, 'accept-all' => $finding->afterConsent]));

        return array_merge(...array_map(fn (string $pass): array => array_map(fn (string $url): string => "{$pass} {$url}", $finding->pages), $passes));
    }
}
