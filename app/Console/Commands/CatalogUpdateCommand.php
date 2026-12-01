<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Projects\UpdateCatalogService;
use App\Enums\CatalogUpdates;
use App\Models\Service;
use App\Support\ServiceCatalog;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Applies newer minor and patch versions of catalogue entries to every
 * service set to update automatically, in every team. It changes drafts
 * only: each update goes live with the project's next publish, approved
 * like any edit, and the service's history shows it as done by the
 * system. A major version waits for a person (ServiceCatalog). Hourly.
 */
class CatalogUpdateCommand extends Command
{
    protected $signature = 'catalog:update';

    protected $description = 'Apply newer minor and patch catalogue versions to services that update automatically';

    public function handle(ServiceCatalog $catalog, UpdateCatalogService $update): int
    {
        $updated = 0;

        Service::query()->withoutTeamScope()
            ->where('catalog_updates', CatalogUpdates::Auto)
            ->where(function (Builder $query) use ($catalog): void {
                foreach ($catalog->all() as $key => $entry) {
                    $query->orWhere(fn (Builder $outdated) => $outdated->where('catalog_key', $key)
                        ->where(fn (Builder $version) => $version->whereNull('catalog_version')->orWhere('catalog_version', '!=', $entry['version'])));
                }
            })
            ->lazyById()
            ->each(function (Service $service) use ($catalog, $update, &$updated): void {
                $entry = $catalog->newer((string) $service->catalog_key, $service->catalog_version);
                if ($entry === null || ServiceCatalog::major($service->catalog_version, $entry['version'])) {
                    return;
                }

                DB::transaction(fn (): Service => $update->execute($service));
                $updated++;
            });

        $this->components->info("Updated {$updated} ".str('service')->plural($updated).'.');

        return self::SUCCESS;
    }
}
