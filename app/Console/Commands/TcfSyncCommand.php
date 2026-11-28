<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Tcf\SyncVendorList;
use App\Models\TcfVendorList;
use Illuminate\Console\Command;

class TcfSyncCommand extends Command
{
    protected $signature = 'tcf:sync';

    protected $description = 'Fetch the IAB Global Vendor List when the cached one has expired';

    public function handle(SyncVendorList $sync): int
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

        return self::SUCCESS;
    }
}
