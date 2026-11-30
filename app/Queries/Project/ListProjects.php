<?php

declare(strict_types=1);

namespace App\Queries\Project;

use App\Data\ListProjectsArgs;
use App\Data\ProjectSummaryData;
use App\Models\Project;
use App\Models\User;
use App\Support\CurrentTeam;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * Projects by name with their live version and whether a publish waits for
 * approval: every client's, or one client's. A client's person may only ask
 * for their own client.
 *
 * @extends Query<ListProjectsArgs>
 */
#[ReactiveQuery('projects.list', result: ProjectSummaryData::class, list: true)]
final class ListProjects extends Query
{
    public static function args(): string
    {
        return ListProjectsArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('viewAny', Project::class);

        $own = $user instanceof User ? $user->clientIdIn(app(CurrentTeam::class)->id()) : null;

        if ($own !== null && $args->clientId !== $own) {
            throw new AuthorizationException;
        }
    }

    /**
     * @return Collection<int, ProjectSummaryData>
     */
    public function handle(Data $args): mixed
    {
        return ProjectSummaryData::collect(
            Project::query()
                ->production()
                ->when($args->clientId !== null, fn ($query) => $query->where('client_id', $args->clientId))
                ->with(ProjectSummaryData::WITH)
                ->orderBy('name')
                ->orderBy('id')
                ->get(),
        );
    }
}
