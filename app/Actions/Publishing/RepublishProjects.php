<?php

declare(strict_types=1);

namespace App\Actions\Publishing;

use App\Enums\PublicationStatus;
use App\Enums\SystemPublication;
use App\Models\Project;
use App\Models\Publication;
use App\Support\CurrentTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Brings the installed runtime to live projects: writes each project's live
 * publication again, exactly as it was published, with the installed build
 * after the config. The project's unpublished edits and a request waiting
 * for approval stay as they are, nobody is asked again and no client
 * approves, since nothing a client decides on changes.
 *
 * A project whose live file already has the installed runtime is left alone,
 * so a second run writes nothing. TCF projects are not touched: their
 * runtime is validated under a CMP version, and `tcf:republish` ships it.
 */
final readonly class RepublishProjects
{
    public function __construct(
        private WritePublication $write,
        private CurrentTeam $team,
    ) {}

    /**
     * @param  list<string>  $keys  project keys; every published project when empty
     * @param  bool  $dryRun  write nothing, answer what would be written
     * @return array{published: list<string>, current: list<string>, tcf: list<string>, failed: array<string, string>} project keys published (in a dry run: that would be), those up to date, TCF projects left alone, and per failed key the error
     */
    public function execute(array $keys = [], bool $dryRun = false): array
    {
        $result = ['published' => [], 'current' => [], 'tcf' => [], 'failed' => []];

        $projects = Project::query()->withoutTeamScope()
            ->when($keys !== [], fn (Builder $query) => $query->whereIn('key', $keys))
            ->whereHas('publications', fn (Builder $query) => $query->withoutGlobalScopes()->where('status', PublicationStatus::Published))
            ->orderBy('key')
            ->get(['id', 'team_id', 'key']);

        foreach ($projects as $project) {
            try {
                $outcome = $this->team->run($project->team_id, fn (): string => DB::transaction(fn (): string => $this->republish($project->id, $dryRun)));
                $result[$outcome][] = $project->key;
            } catch (Throwable $error) {
                report($error);
                $result['failed'][$project->key] = $error->getMessage();
            }
        }

        return $result;
    }

    /** @return 'published'|'current'|'tcf' */
    private function republish(string $id, bool $dryRun): string
    {
        // Locked before its live publication is read, so a publish in between is not undone.
        $project = Project::query()->lockForUpdate()->findOrFail($id);
        $live = $project->livePublication()->firstOrFail();

        if (isset($live->config->tcf)) {
            return 'tcf';
        }
        if (WritePublication::runtimeOf($project, (int) $live->config_version) === $this->write->runtimeFor($live->config)) {
            return 'current';
        }
        if ($dryRun) {
            return 'published';
        }

        $compiled = new Compiled(Compiled::object($live->config), Compiled::object($live->locales), $live->scope, []);
        $publication = new Publication([
            'project_id' => $project->id,
            'status' => PublicationStatus::Pending,
            'config' => $compiled->config,
            'locales' => $compiled->locales,
            'scope' => $compiled->scope,
            'catalog' => $live->catalog,
        ]);
        $publication->team_id = $project->team_id;
        $publication->system = SystemPublication::RuntimeUpdate;
        $this->write->execute($project, $publication, $compiled);
        Log::info('Project republished with the installed runtime', [
            'project' => $project->key,
            'team' => $project->team_id,
            'version' => $publication->config_version,
        ]);

        return 'published';
    }
}
