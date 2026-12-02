<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Projects\UpdateCatalogService;
use App\Actions\Publishing\PublishCatalogPatches;
use App\Enums\CatalogUpdates;
use App\Models\Project;
use App\Models\Publication;
use App\Models\Service;
use App\Support\CurrentTeam;
use App\Support\ServiceCatalog;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Applies newer minor and patch versions of catalogue entries to every
 * service set to update automatically, in every team; the service's history
 * shows it as done by the system. Patches come first and publish by
 * themselves when the project has nothing else waiting (decision 0027,
 * PublishCatalogPatches). A minor version changes the draft only and goes
 * live with the project's next publish, approved like any edit. A major
 * version waits for a person (ServiceCatalog). Hourly.
 */
class CatalogUpdateCommand extends Command
{
    protected $signature = 'catalog:update';

    protected $description = 'Apply newer minor and patch catalogue versions to services that update automatically';

    public function handle(ServiceCatalog $catalog, UpdateCatalogService $update, PublishCatalogPatches $patches, CurrentTeam $team): int
    {
        $updated = 0;
        $published = 0;
        $failed = 0;

        $projects = $this->outdated($catalog)->distinct()->pluck('team_id', 'project_id');

        foreach ($projects as $projectId => $teamId) {
            try {
                [$services, $publication] = $team->run($teamId, fn (): array => DB::transaction(
                    fn (): array => $this->updateProject((string) $projectId, $catalog, $update, $patches),
                ));
            } catch (Throwable $error) {
                // One project's failure (a full publish disk) keeps no other project waiting.
                report($error);
                $failed++;

                continue;
            }

            $updated += $services;
            $published += $publication === null ? 0 : 1;
        }

        $this->components->info("Updated {$updated} ".str('service')->plural($updated).'.');
        if ($published > 0) {
            $this->components->info("Published {$published} ".str('project')->plural($published).'.');
        }
        if ($failed > 0) {
            $this->components->error("{$failed} ".str('project')->plural($failed).' failed, see the log.');
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return array{int, Publication|null} how many services were updated, and the publish of their patches
     */
    private function updateProject(string $projectId, ServiceCatalog $catalog, UpdateCatalogService $update, PublishCatalogPatches $patches): array
    {
        /** @var Collection<int, Service> $due */
        $due = $this->outdated($catalog)->where('project_id', $projectId)->orderBy('id')->get()->toBase()
            ->filter(function (Service $service) use ($catalog): bool {
                $entry = $catalog->newer((string) $service->catalog_key, $service->catalog_version);

                return $entry !== null && ! ServiceCatalog::major($service->catalog_version, $entry['version']);
            });
        [$patch, $minor] = $due->partition(
            fn (Service $service): bool => ServiceCatalog::patch($service->catalog_version, $catalog->all()[(string) $service->catalog_key]['version']),
        );

        $publication = $patch->isEmpty() ? null : $patches->execute(Project::query()->findOrFail($projectId), $patch);
        $minor->each(fn (Service $service): Service => $update->execute($service));

        return [$due->count(), $publication];
    }

    /**
     * Services set to update automatically whose entry has another version, in every team.
     *
     * @return Builder<Service>
     */
    private function outdated(ServiceCatalog $catalog): Builder
    {
        return Service::query()->withoutTeamScope()
            ->where('catalog_updates', CatalogUpdates::Auto)
            ->where(function (Builder $query) use ($catalog): void {
                foreach ($catalog->all() as $key => $entry) {
                    $query->orWhere(fn (Builder $outdated) => $outdated->where('catalog_key', $key)
                        ->where(fn (Builder $version) => $version->whereNull('catalog_version')->orWhere('catalog_version', '!=', $entry['version'])));
                }
            });
    }
}
