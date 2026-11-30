<?php

declare(strict_types=1);

namespace App\Queries\Project;

use App\Data\ListProjectsArgs;
use App\Data\ProjectActivityData;
use App\Enums\PublicationStatus;
use App\Enums\ScanStatus;
use App\Models\Project;
use App\Models\Publication;
use App\Models\Scan;
use App\Queries\Concerns\NarrowsToClient;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * The latest publishes and ended scans, newest first: every client's
 * projects, or one client's.
 *
 * @extends Query<ListProjectsArgs>
 */
#[ReactiveQuery('projects.activity', result: ProjectActivityData::class, list: true)]
final class ListActivity extends Query
{
    use NarrowsToClient;

    private const int LIMIT = 10;

    public static function args(): string
    {
        return ListProjectsArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('viewAny', Project::class);
        $this->authorizeClient($user, $args->clientId);
    }

    /**
     * @return array<int, ProjectActivityData>
     */
    public function handle(Data $args): array
    {
        $projects = Project::query()
            ->production()
            ->when($args->clientId !== null, fn ($query) => $query->where('client_id', $args->clientId))
            ->with('client')
            ->get()
            ->keyBy('id');

        $publishes = Publication::query()
            ->whereIn('project_id', $projects->keys())
            ->where('status', PublicationStatus::Published)
            ->with('requester')
            ->orderByDesc('published_at')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (Publication $publication): ProjectActivityData => new ProjectActivityData(
                id: $publication->id,
                type: 'publish',
                projectId: $publication->project_id,
                projectName: $projects[$publication->project_id]->name,
                clientName: $projects[$publication->project_id]->client->name,
                at: $publication->published_at?->toIso8601String() ?? '',
                version: $publication->config_version,
                by: $publication->requester?->name,
            ));

        $scans = Scan::query()
            ->whereIn('project_id', $projects->keys())
            ->whereIn('status', [ScanStatus::Done, ScanStatus::Failed])
            ->orderByDesc('finished_at')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (Scan $scan): ProjectActivityData => new ProjectActivityData(
                id: $scan->id,
                type: 'scan',
                projectId: $scan->project_id,
                projectName: $projects[$scan->project_id]->name,
                clientName: $projects[$scan->project_id]->client->name,
                at: $scan->finished_at?->toIso8601String() ?? '',
                violations: $scan->status === ScanStatus::Done ? $scan->violations : null,
                failed: $scan->status === ScanStatus::Failed,
            ));

        return $publishes->toBase()->merge($scans)->sortByDesc('at')->take(self::LIMIT)->values()->all();
    }
}
