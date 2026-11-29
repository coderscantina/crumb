<?php

declare(strict_types=1);

namespace App\Queries\Scan;

use App\Actions\Scanning\FindingMatcher;
use App\Data\FindingData;
use App\Data\ScanArgs;
use App\Data\ScanData;
use App\Data\ScanFindingsData;
use App\Models\Scan;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\Dep;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * What one scan found, matched against the project's services as they are
 * now, so adding a service from a finding updates the list at once.
 * Violations come first, then findings no service covers, then the rest.
 *
 * @extends Query<ScanArgs>
 */
#[ReactiveQuery('scans.findings', result: ScanFindingsData::class)]
final class ListFindings extends Query
{
    public static function args(): string
    {
        return ScanArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('view', Scan::query()->findOrFail($args->scanId)->project);
    }

    /**
     * @return array<int, Dep>
     */
    public function reads(Data $args): array
    {
        $project = Scan::query()->whereKey($args->scanId)->value('project_id');

        return [
            Dep::eq('scans', 'id', $args->scanId),
            Dep::eq('scan_findings', 'scan_id', $args->scanId),
            is_string($project) ? Dep::eq('services', 'project_id', $project) : Dep::table('services'),
        ];
    }

    public function handle(Data $args): ScanFindingsData
    {
        $scan = Scan::query()->with(['project', 'requester', 'findings'])->findOrFail($args->scanId);

        return new ScanFindingsData(scan: ScanData::fromModel($scan), projectId: $scan->project_id, findings: FindingData::ofScan($scan, FindingMatcher::for($scan->project)));
    }
}
