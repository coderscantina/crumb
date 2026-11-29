<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Tcf\SuspendTcf;
use App\Models\Project;
use App\Models\TcfSuspension;
use App\Models\Team;
use Illuminate\Console\Command;

/**
 * The operator's switch for a publisher who misuses the CMP (docs/tcf.md):
 * TCF off for one project or a whole team, published at once, or lifted
 * again. Without options it lists the active suspensions.
 */
class TcfSuspendCommand extends Command
{
    protected $signature = 'tcf:suspend
        {--project= : The project key}
        {--team= : The team ID, for every project of the team}
        {--reason= : Why, kept with the suspension}
        {--lift : Lift the suspension instead; the next publish brings TCF back}';

    protected $description = 'Suspend TCF for a project or a team, publishing it off at once, or lift the suspension';

    public function handle(SuspendTcf $suspend): int
    {
        $key = $this->option('project');
        $teamId = $this->option('team');
        if ($key === null && $teamId === null) {
            return $this->list();
        }
        if ($key !== null && $teamId !== null) {
            $this->components->error('Name a project or a team, not both.');

            return self::INVALID;
        }

        $project = $key !== null ? Project::query()->withoutTeamScope()->where('key', $key)->first() : null;
        $teamId = $project->team_id ?? $teamId;
        if (($key !== null && $project === null) || ! Team::query()->whereKey($teamId)->exists()) {
            $this->components->error('No such '.($key !== null ? 'project' : 'team').'.');

            return self::FAILURE;
        }

        if ($this->option('lift')) {
            $suspension = TcfSuspension::query()->whereNull('lifted_at')->where('team_id', $teamId)->where('project_id', $project?->id)->first();
            if ($suspension === null) {
                $this->components->error('TCF is not suspended there.');

                return self::FAILURE;
            }
            $suspend->lift($suspension, null);
            $this->components->info('Lifted. The next publish brings TCF back.');

            return self::SUCCESS;
        }

        $reason = trim((string) $this->option('reason'));
        if ($reason === '') {
            $this->components->error('Give the reason with --reason.');

            return self::INVALID;
        }

        $off = $suspend->suspend((string) $teamId, $project, $reason, null);
        $this->components->info('Suspended. TCF went off on '.count($off).' live '.str('project')->plural(count($off)).($off !== [] ? ': '.implode(', ', $off) : '').'.');

        return self::SUCCESS;
    }

    private function list(): int
    {
        $active = TcfSuspension::query()->whereNull('lifted_at')->with('project')->orderBy('id')->get();
        if ($active->isEmpty()) {
            $this->components->info('No TCF suspension is active.');

            return self::SUCCESS;
        }

        $this->table(['Team', 'Project', 'Since', 'Reason'], $active->map(fn (TcfSuspension $suspension): array => [
            $suspension->team_id,
            $suspension->project->key ?? 'every project',
            $suspension->created_at?->toDateTimeString(),
            $suspension->reason,
        ])->all());

        return self::SUCCESS;
    }
}
