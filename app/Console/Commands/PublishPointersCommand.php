<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Publishing\WritePublication;
use App\Enums\PublicationStatus;
use App\Models\Project;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Points every published project's `p_<key>.js` at its newest committed
 * version again (docs/publishing.md). For the operator after a publish that
 * committed but could not move its pointer, which the publish reported; safe
 * to run at any time, since it writes only what is live already.
 */
class PublishPointersCommand extends Command
{
    protected $signature = 'publish:pointers
        {project?* : Project keys; every published project when none are given}';

    protected $description = 'Point each published project\'s pointer file at its newest committed version again';

    public function handle(WritePublication $write): int
    {
        /** @var list<string> $keys */
        $keys = (array) $this->argument('project');
        $missing = 0;

        Project::query()->withoutTeamScope()
            ->when($keys !== [], fn (Builder $query) => $query->whereIn('key', $keys))
            ->whereHas('publications', fn (Builder $query) => $query->where('status', PublicationStatus::Published))
            ->orderBy('key')
            ->each(function (Project $project) use ($write, &$missing): void {
                $version = $write->point($project);

                if ($version === null) {
                    $missing++;
                    $this->components->warn("{$project->key}: the project file of its live version is missing.");
                } else {
                    $this->components->info("{$project->key}: points at version {$version}.");
                }
            });

        return $missing === 0 ? self::SUCCESS : self::FAILURE;
    }
}
