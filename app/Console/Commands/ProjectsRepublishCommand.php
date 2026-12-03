<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Publishing\RepublishProjects;
use Illuminate\Console\Command;

/**
 * The operator's way to bring an upgrade's banner runtime to live sites
 * without waiting for each project's next publish (docs/publishing.md).
 * Safe to run again: projects with the installed runtime are left alone.
 */
class ProjectsRepublishCommand extends Command
{
    protected $signature = 'projects:republish
        {project?* : Project keys; every published project when none are given}
        {--dry-run : Name the projects it would republish, and write nothing}';

    protected $description = 'Republish live projects as they are with the installed banner runtime';

    public function handle(RepublishProjects $republish): int
    {
        /** @var list<string> $keys */
        $keys = array_values((array) $this->argument('project'));
        $dryRun = (bool) $this->option('dry-run');
        $result = $republish->execute($keys, $dryRun);

        $this->components->info(($dryRun ? 'Would republish ' : 'Republished ').$this->projects($result['published']).'.');
        if ($result['current'] !== []) {
            $this->components->info('Already on the installed runtime: '.$this->projects($result['current']).'.');
        }
        if ($result['tcf'] !== []) {
            $this->components->warn('Left alone, use tcf:republish for TCF: '.$this->projects($result['tcf']).'.');
        }
        foreach ($result['failed'] as $key => $error) {
            $this->components->error("Not republished: {$key}: {$error}");
        }

        $unknown = array_diff($keys, $result['published'], $result['current'], $result['tcf'], array_keys($result['failed']));
        if ($unknown !== []) {
            $this->components->error('Not published, or unknown: '.implode(', ', $unknown).'.');
        }

        return $result['failed'] === [] && $unknown === [] ? self::SUCCESS : self::FAILURE;
    }

    /** @param  list<string>  $keys */
    private function projects(array $keys): string
    {
        return count($keys).' '.str('project')->plural(count($keys)).($keys === [] ? '' : ': '.implode(', ', $keys));
    }
}
