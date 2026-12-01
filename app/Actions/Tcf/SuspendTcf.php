<?php

declare(strict_types=1);

namespace App\Actions\Tcf;

use App\Actions\Publishing\Compiled;
use App\Actions\Publishing\WritePublication;
use App\Enums\PublicationStatus;
use App\Enums\SystemPublication;
use App\Models\Project;
use App\Models\Publication;
use App\Models\TcfSuspension;
use App\Models\User;
use App\Support\CurrentTeam;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * The operator's switch for a publisher who misuses the CMP (TCF Policy,
 * G3): TCF goes off for one project or for every project of a team, at
 * once and until it is lifted, with who and why on record.
 *
 * Suspending writes every affected live publication again without its TCF
 * part, as a system publication nobody approves, and supersedes a request
 * waiting for approval that would bring TCF back. The project's other
 * unpublished edits stay unpublished. While suspended, a publish compiles
 * no TCF (CompileTcf). Lifting publishes nothing: the next publish brings
 * TCF back.
 */
final readonly class SuspendTcf
{
    public function __construct(
        private WritePublication $write,
        private CurrentTeam $team,
    ) {}

    /**
     * @return array<int, string> keys of the projects whose TCF went off
     */
    public function suspend(string $teamId, ?Project $project, string $reason, ?User $by): array
    {
        $suspension = TcfSuspension::query()->create([
            'team_id' => $teamId,
            'project_id' => $project?->id,
            'reason' => $reason,
            'suspended_by' => $by?->id,
        ]);

        return $this->team->run($teamId, function () use ($suspension, $by): array {
            $projects = Project::query()
                ->when($suspension->project_id !== null, fn ($query) => $query->whereKey($suspension->project_id))
                ->with(['livePublication', 'pendingPublication'])
                ->orderBy('id')
                ->get();

            $off = [];
            foreach ($projects as $project) {
                if ($this->switchOff($project, $by)) {
                    $off[] = $project->key;
                }
            }

            return $off;
        });
    }

    public function lift(TcfSuspension $suspension, ?User $by): void
    {
        $suspension->update(['lifted_at' => now(), 'lifted_by' => $by?->id]);
    }

    /** Whether the live files had TCF and were written again without it. */
    private function switchOff(Project $project, ?User $by): bool
    {
        return DB::transaction(function () use ($project, $by): bool {
            $pending = $project->pendingPublication;
            if ($pending !== null && isset($pending->config->tcf)) {
                $pending->status = PublicationStatus::Superseded;
                $pending->save();
            }

            $live = $project->livePublication;
            if ($live === null || ! isset($live->config->tcf)) {
                return false;
            }

            $compiled = self::withoutTcf($live);
            $publication = new Publication([
                'project_id' => $project->id,
                'status' => PublicationStatus::Pending,
                'config' => $compiled->config,
                'locales' => $compiled->locales,
                'scope' => $compiled->scope,
                'catalog' => $live->catalog,
                'requested_by' => $by?->id,
            ]);
            $publication->team_id = $project->team_id;
            $publication->system = SystemPublication::TcfSuspended;
            $this->write->execute($project, $publication, $compiled);

            return true;
        });
    }

    /** The publication's files as a project without TCF compiles them. */
    private static function withoutTcf(Publication $publication): Compiled
    {
        $config = Compiled::object($publication->config);
        $config->tcf = null;
        $scope = [...$publication->scope, 'tcf' => null];

        /** @var stdClass $service */
        foreach ($config->services as $service) {
            $service->tcfVendor = null;
            if (isset($service->load)) {
                unset($service->load);
                $scope['services'][$service->key] = $service->category;
            }
        }

        $locales = Compiled::object($publication->locales);
        /** @var stdClass $file */
        foreach ((array) $locales as $file) {
            unset($file->tcf);
        }

        return new Compiled($config, $locales, $scope, []);
    }
}
