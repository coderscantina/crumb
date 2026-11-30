<?php

declare(strict_types=1);

namespace App\Queries\Scan;

use App\Data\ProjectArgs;
use App\Data\ScanData;
use App\Data\ScanOverviewData;
use App\Enums\ScanDriver;
use App\Models\Project;
use App\Models\Scan;
use App\Models\ScanSettings;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\Dep;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * A project's scanning: whether it is scanned weekly, where scans start, the
 * driver of this install, and the latest ten scans, newest first.
 *
 * @extends Query<ProjectArgs>
 */
#[ReactiveQuery('scans.overview', result: ScanOverviewData::class)]
final class ScanOverview extends Query
{
    public static function args(): string
    {
        return ProjectArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('view', Project::query()->findOrFail($args->projectId));
    }

    /**
     * @return array<int, Dep>
     */
    public function reads(Data $args): array
    {
        return [
            Dep::eq('scans', 'project_id', $args->projectId),
            Dep::eq('scan_settings', 'project_id', $args->projectId),
            Dep::eq('projects', 'id', $args->projectId),
        ];
    }

    public function handle(Data $args): ScanOverviewData
    {
        $project = Project::query()->findOrFail($args->projectId);
        $settings = ScanSettings::for($project);

        return new ScanOverviewData(
            driver: ScanDriver::configured(),
            weekly: $settings->weekly,
            startUrls: $settings->start_urls,
            defaultStartUrls: ScanSettings::defaultStartUrls($project),
            scans: ScanData::collect(Scan::query()->where('project_id', $project->id)->with('requester')->orderByDesc('id')->limit(10)->get()->all()),
            basicAuthUsername: $settings->basic_auth['username'] ?? null,
        );
    }
}
