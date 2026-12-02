<?php

declare(strict_types=1);

namespace App\Queries\Project;

use App\Actions\Publishing\Compiled;
use App\Actions\Publishing\CompileProject;
use App\Actions\Publishing\DescribeChanges;
use App\Data\PreviewBannerData;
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
 * publish, whether it would ask visitors again, and what it changes against
 * the live version. A request waiting for the client is described the same
 * way and comes with its id, so the client's people see and approve the
 * request as it was made, never the draft as it is being edited. Both the
 * live banner and the requested one come along to be drawn side by side.
 *
 * @extends Query<ProjectArgs>
 */
#[ReactiveQuery('projects.preview', result: PreviewData::class)]
final class PreviewProject extends Query
{
    public function __construct(
        private readonly CompileProject $compile,
        private readonly DescribeChanges $describe,
    ) {}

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
        $project = Project::query()->with(['livePublication', 'pendingPublication'])->findOrFail($args->projectId);
        $live = $project->livePublication;
        $pending = $project->pendingPublication;
        $compiled = $this->compile->execute($project);
        $version = ($live->config_version ?? 0) + 1;
        $asksAgain = $compiled->scopeChangedFrom($live?->scope);
        $pendingAsksAgain = $pending !== null && ($pending->ask_again_reason !== null || (new Compiled($pending->config, $pending->locales, $pending->scope, []))->scopeChangedFrom($live?->scope));
        $base = $pending ?? $live;
        $localesBase = Project::publishUrl()."/l/{$project->key}.v{$version}/";

        return new PreviewData(
            config: Compiled::stamp($compiled->config, $version, $asksAgain ? ($live->scope_version ?? 0) + 1 : (int) $live?->scope_version, $localesBase),
            locales: $compiled->locales,
            problems: $compiled->problems,
            asksAgain: $asksAgain,
            nextVersion: $version,
            changes: $live ? $this->describe->execute($live->config, $live->locales, $compiled->config, $compiled->locales, $live->catalog ?? [], $project->catalogVersions()) : [],
            unchanged: $base !== null && $this->describe->same($base->config, $base->locales, $compiled->config, $compiled->locales),
            pendingChanges: match (true) {
                $pending === null => null,
                $live === null => [],
                default => $this->describe->execute($live->config, $live->locales, $pending->config, $pending->locales, $live->catalog ?? [], $pending->catalog ?? []),
            },
            pendingAsksAgain: $pendingAsksAgain,
            pendingId: $pending?->id,
            live: $live === null ? null : PreviewBannerData::of($live->config, $live->locales),
            // A request is stored as compiled; stamped like the preview, so it draws the same way.
            pending: $pending === null ? null : PreviewBannerData::of(Compiled::stamp($pending->config, $version, (int) $live?->scope_version, $localesBase), $pending->locales),
        );
    }
}
