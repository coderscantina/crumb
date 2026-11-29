<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Cache\DatabaseStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Deletes expired rows of the database cache store. Laravel removes an
 * expired row only when its key is read again, so the consent endpoint's
 * per-network counters of networks that never return would stay for good.
 * Scheduled hourly when the default cache store is the database, as on a
 * shared host.
 */
class PruneDatabaseCacheCommand extends Command
{
    protected $signature = 'cache:prune-database';

    protected $description = 'Delete expired rows of the database cache store';

    private const int BATCH = 5_000;

    public function handle(): int
    {
        $store = Cache::store()->getStore();

        if (! $store instanceof DatabaseStore) {
            $this->components->info('The default cache store is not the database; nothing to prune.');

            return self::SUCCESS;
        }

        $table = (string) config('cache.stores.'.config('cache.default').'.table', 'cache');
        $total = 0;

        do {
            $deleted = $store->getConnection()->table($table)
                ->where('expiration', '<=', now()->getTimestamp())
                ->limit(self::BATCH)
                ->delete();
            $total += $deleted;
        } while ($deleted === self::BATCH);

        $this->components->info("Deleted {$total} expired cache row(s).");

        return self::SUCCESS;
    }
}
