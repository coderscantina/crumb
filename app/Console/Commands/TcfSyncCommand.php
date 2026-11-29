<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Tcf\RepublishTcfProjects;
use App\Actions\Tcf\SyncVendorList;
use App\Models\TcfVendorList;
use Illuminate\Console\Command;

/**
 * Fetches the Global Vendor List once the cached one has expired. A new
 * version republishes every TCF project as a system publication (0023).
 */
class TcfSyncCommand extends Command
{
    protected $signature = 'tcf:sync';

    protected $description = 'Fetch the IAB Global Vendor List when the cached one has expired, and republish TCF projects on a new one';

    public function handle(SyncVendorList $sync, RepublishTcfProjects $republish): int
    {
        if (config('crumb.tcf.cmp_id') === null) {
            $this->components->info('TCF is off: CRUMB_TCF_CMP_ID is not set.');

            return self::SUCCESS;
        }

        $list = $sync->execute();
        $current = $list ?? TcfVendorList::latest();

        $this->components->info($list !== null
            ? "Stored Global Vendor List version {$list->version}."
            : 'Global Vendor List unchanged'.($current !== null ? " at version {$current->version}." : ', none stored yet.'));

        if ($list === null) {
            return self::SUCCESS;
        }

        $result = $republish->execute();
        $this->components->info('Republished '.count($result['published']).' TCF '.str('project')->plural(count($result['published'])).'.');
        foreach ($result['skipped'] as $key => $problem) {
            $this->components->warn("Not republished: {$key}: ".__($problem));
        }

        return $result['skipped'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
