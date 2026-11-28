<?php

declare(strict_types=1);

namespace App\Queries\ManagedScript;

use App\Data\ManagedScriptData;
use App\Data\ProjectArgs;
use App\Models\ManagedScript;
use App\Models\Project;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\Dep;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * The tags crumb hosts for a project, in the order they are injected.
 *
 * @extends Query<ProjectArgs>
 */
#[ReactiveQuery('managedScripts.list', result: ManagedScriptData::class, list: true)]
final class ListManagedScript extends Query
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
     * Every project's managed scripts share one table.
     *
     * @return array<int, Dep>
     */
    public function reads(Data $args): array
    {
        return [Dep::eq('managed_scripts', 'project_id', $args->projectId)];
    }

    /**
     * @return Collection<int, ManagedScriptData>
     */
    public function handle(Data $args): mixed
    {
        return ManagedScript::query()->where('project_id', $args->projectId)->orderBy('id')->get()
            ->map(fn (ManagedScript $script): ManagedScriptData => ManagedScriptData::fromModel($script));
    }
}
