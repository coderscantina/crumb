<?php

declare(strict_types=1);

namespace App\Queries\Project;

use App\Actions\Publishing\Compiled;
use App\Actions\Publishing\CompileProject;
use App\Data\PreviewData;
use App\Data\ProjectArgs;
use App\Models\Project;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * The project compiled as the next publish would write it, for the banner
 * preview and the publish panel: the config and locale files, what blocks a
 * publish, and whether it would ask visitors again.
 *
 * @extends Query<ProjectArgs>
 */
#[ReactiveQuery('projects.preview', result: PreviewData::class)]
final class PreviewProject extends Query
{
    public function __construct(private readonly CompileProject $compile) {}

    public static function args(): string
    {
        return ProjectArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('view', Project::query()->findOrFail($args->projectId));
    }

    public function handle(Data $args): PreviewData
    {
        $project = Project::query()->with('livePublication')->findOrFail($args->projectId);
        $live = $project->livePublication;
        $compiled = $this->compile->execute($project);
        $version = ($live->config_version ?? 0) + 1;
        $asksAgain = $compiled->scopeChangedFrom($live?->scope);

        return new PreviewData(
            config: Compiled::stamp($compiled->config, $version, $asksAgain ? ($live->scope_version ?? 0) + 1 : (int) $live?->scope_version, Project::publishUrl()."/l/{$project->key}.v{$version}/"),
            locales: $compiled->locales,
            problems: $compiled->problems,
            asksAgain: $asksAgain,
            nextVersion: $version,
        );
    }
}
