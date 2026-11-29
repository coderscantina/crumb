<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Tcf\RepublishTcfProjects;
use Illuminate\Console\Command;

/**
 * The operator's republish of every project whose live publication has TCF,
 * for an urgent fix (docs/tcf.md): the TCF part compiled again with the
 * stored vendor list and shipped with the installed runtime at once, as a
 * system publication no client approves. A new vendor list keeps each
 * project's runtime instead, unless CRUMB_TCF_CMP_VERSION was raised.
 */
class TcfRepublishCommand extends Command
{
    protected $signature = 'tcf:republish
        {--dry-run : Name the projects it would republish, and write nothing}';

    protected $description = 'Republish every live TCF project with the installed runtime, for an urgent fix';

    public function handle(RepublishTcfProjects $republish): int
    {
        if (config('crumb.tcf.cmp_id') === null) {
            $this->components->info('TCF is off: CRUMB_TCF_CMP_ID is not set.');

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');
        $result = $republish->execute(onPurpose: true, dryRun: $dryRun);
        $count = count($result['published']);
        $projects = $count.' TCF '.str('project')->plural($count).($count > 0 ? ': '.implode(', ', $result['published']) : '');
        $this->components->info(($dryRun ? 'Would republish ' : 'Republished ').$projects.'.');

        foreach ($result['skipped'] as $key => $problem) {
            $this->components->warn("Not republished: {$key}: ".__($problem));
        }

        $version = (int) config('crumb.tcf.cmp_version');
        $this->components->info("CMP version in the new TC strings: {$version}. Raise CRUMB_TCF_CMP_VERSION with any change to the TCF screens, texts, signals or __tcfapi (docs/google-certification.md).");

        return $result['skipped'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
