<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\ServiceCatalog;
use Illuminate\Console\Command;

/**
 * Rewrites resources/catalog/services.lock.json from the service catalogue.
 * It refuses while an entry is changed without a new version or carries a
 * version that is not MAJOR.MINOR.PATCH, so the lock only moves together
 * with the versions projects are updated by (ServiceCatalog).
 */
class CatalogLockCommand extends Command
{
    protected $signature = 'catalog:lock';

    protected $description = 'Rewrite the service catalogue lock after raising entry versions';

    public function handle(ServiceCatalog $catalog): int
    {
        $invalid = array_keys(array_filter($catalog->all(), fn (array $entry): bool => preg_match(ServiceCatalog::SEMVER, $entry['version']) !== 1));
        foreach ($invalid as $key) {
            $this->components->error("{$key}: the version is not MAJOR.MINOR.PATCH.");
        }

        foreach ($catalog->unversioned() as $key) {
            $this->components->error("{$key}: changed without a new version. Raise it (docs/managed-scripts.md#catalogue-versions) and add a line to `changes`.");
        }

        if ($invalid !== [] || $catalog->unversioned() !== []) {
            return self::FAILURE;
        }

        $json = json_encode($catalog->lock(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        // Two spaces, as oxfmt formats JSON.
        file_put_contents(ServiceCatalog::lockPath(), preg_replace_callback('/^ +/m', fn (array $indent): string => str_repeat(' ', intdiv(strlen($indent[0]), 2)), $json)."\n");
        $this->components->info('Wrote services.lock.json for '.count($catalog->all()).' entries.');

        return self::SUCCESS;
    }
}
