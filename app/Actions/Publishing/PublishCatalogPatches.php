<?php

declare(strict_types=1);

namespace App\Actions\Publishing;

use App\Actions\Projects\UpdateCatalogService;
use App\Enums\PublicationStatus;
use App\Enums\SystemPublication;
use App\Models\Project;
use App\Models\Publication;
use App\Models\Service;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Applies patch versions of catalogue entries to a project's services and
 * publishes them by itself, without the client's approval (decision 0027).
 * A patch corrects what the banner says and adds nothing.
 *
 * It publishes only when the live version is exactly the draft plus the
 * patches: nothing else is unpublished, no request waits for the client, the
 * draft may be published and no visitor is asked again. Otherwise the patches
 * stay in the draft and go out with the next publish. The live version's
 * runtime stays, so an upgrade of crumb never reaches visitors this way.
 */
final readonly class PublishCatalogPatches
{
    public function __construct(
        private UpdateCatalogService $update,
        private CompileProject $compile,
        private DescribeChanges $describe,
        private WritePublication $write,
    ) {}

    /**
     * Run in the project's team and in a transaction.
     *
     * @param  Collection<int, Service>  $services  the project's, each with a patch version due
     * @return Publication|null what went live, null when the patches wait in the draft
     */
    public function execute(Project $project, Collection $services): ?Publication
    {
        $live = $this->liveWithoutEdits($project);
        $services->each(fn (Service $service): Service => $this->update->execute($service));
        if ($live === null) {
            return null;
        }

        // Read again: the project above was compiled with the services as they were.
        $project = Project::query()->findOrFail($project->id);
        $compiled = $this->compile->execute($project);
        $runtime = WritePublication::runtimeOf($project, (int) $live->config_version);
        if ($runtime === null
            || $compiled->problems !== []
            || $compiled->scopeChangedFrom($live->scope)
            || $this->describe->same($live->config, $live->locales, $compiled->config, $compiled->locales)) {
            return null;
        }

        $publication = new Publication([
            'project_id' => $project->id,
            'status' => PublicationStatus::Pending,
            'config' => $compiled->config,
            'locales' => $compiled->locales,
            'scope' => $compiled->scope,
            'catalog' => $project->catalogVersions(),
        ]);
        $publication->team_id = $project->team_id;
        $publication->system = SystemPublication::CatalogPatch;
        $this->write->execute($project, $publication, $compiled, $runtime);
        Log::info('Catalogue patch published', [
            'project' => $project->key,
            'team' => $project->team_id,
            'version' => $publication->config_version,
            'services' => $services->pluck('catalog_version', 'key')->all(),
        ]);

        return $publication;
    }

    /** The live version when the draft is the same and no request waits, else null. */
    private function liveWithoutEdits(Project $project): ?Publication
    {
        $live = $project->livePublication()->first();
        if ($live === null || $project->pendingPublication()->exists()) {
            return null;
        }
        $draft = $this->compile->execute($project);

        return $this->describe->same($live->config, $live->locales, $draft->config, $draft->locales) ? $live : null;
    }
}
