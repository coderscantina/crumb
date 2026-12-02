<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Tcf\RepublishTcfProjects;
use App\Actions\Tcf\SyncAtpList;
use App\Actions\Tcf\SyncCmpList;
use App\Actions\Tcf\SyncVendorList;
use App\Models\TcfVendorList;
use Illuminate\Console\Command;
use Throwable;

/**
 * Fetches each list TCF depends on once its cached copy has expired: IAB's
 * CMP list, Google's ad tech providers and the Global Vendor List. A new vendor list republishes every
 * TCF project as a system publication (0023). One list failing does not
 * stop the others.
 */
class TcfSyncCommand extends Command
{
    protected $signature = 'tcf:sync';

    protected $description = 'Fetch the lists TCF depends on when their cached copies have expired, and republish TCF projects on a new vendor list';

    public function handle(SyncCmpList $cmps, SyncAtpList $atps, SyncVendorList $vendors, RepublishTcfProjects $republish): int
    {
        if (config('crumb.tcf.cmp_id') === null) {
            $this->components->info('TCF is off: CRUMB_TCF_CMP_ID is not set.');

            return self::SUCCESS;
        }

        $failed = false;
        $attempt = function (string $what, callable $sync) use (&$failed): void {
            try {
                $sync();
            } catch (Throwable $error) {
                report($error);
                $failed = true;
                $this->components->error("{$what}: {$error->getMessage()}");
            }
        };

        $attempt('CMP list', function () use ($cmps): void {
            $list = $cmps->execute();
            $this->components->info($list !== null ? 'Stored the CMP list with '.count($list->entries).' CMPs.' : 'CMP list still fresh.');
        });

        $attempt('Ad tech provider list', function () use ($atps): void {
            $list = $atps->execute();
            $this->components->info($list !== null ? 'Stored Google\'s ad tech provider list with '.count($list->entries).' providers.' : 'Ad tech provider list still fresh.');
        });

        $attempt('Global Vendor List', function () use ($vendors, $republish, &$failed): void {
            $list = $vendors->execute();
            $current = $list ?? TcfVendorList::latest();
            $this->components->info($list !== null
                ? "Stored Global Vendor List version {$list->version}."
                : 'Global Vendor List unchanged'.($current !== null ? " at version {$current->version}." : ', none stored yet.'));

            // Every run, not only on a new list: a project that failed to
            // republish is tried again, and projects already on the list are
            // left alone (RepublishTcfProjects).
            $result = $republish->execute();
            $this->components->info('Republished '.count($result['published']).' TCF '.str('project')->plural(count($result['published'])).'.');
            if ($result['installed'] !== []) {
                $this->components->info('With the installed runtime, since CRUMB_TCF_CMP_VERSION changed: '.implode(', ', $result['installed']).'.');
            }
            foreach ($result['skipped'] as $key => $problem) {
                $failed = true;
                $this->components->warn("Not republished: {$key}: ".__($problem));
            }
        });

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
