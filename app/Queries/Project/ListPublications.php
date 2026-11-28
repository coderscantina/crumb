<?php

declare(strict_types=1);

namespace App\Queries\Project;

use App\Data\ProjectArgs;
use App\Data\PublicationData;
use App\Models\Project;
use App\Models\Publication;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\Dep;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * A project's latest publishes, newest first: what went live when, which
 * publishes asked visitors again, and who requested and approved them.
 *
 * @extends Query<ProjectArgs>
 */
#[ReactiveQuery('projects.publications', result: PublicationData::class, list: true)]
final class ListPublications extends Query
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
        return [Dep::eq('publications', 'project_id', $args->projectId)];
    }

    /**
     * @return Collection<int, PublicationData>
     */
    public function handle(Data $args): mixed
    {
        return PublicationData::collect(
            Publication::query()
                ->where('project_id', $args->projectId)
                ->with(['requester', 'decider'])
                ->orderByDesc('id')
                ->limit(25)
                ->get(),
        );
    }
}
