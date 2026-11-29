<?php

declare(strict_types=1);

namespace App\Actions\Tcf;

use App\Actions\Publishing\Compiled;
use App\Actions\Publishing\WritePublication;
use App\Enums\PublicationStatus;
use App\Enums\SystemPublication;
use App\Models\Project;
use App\Models\Publication;
use App\Models\TcfSetting;
use App\Support\CurrentTeam;
use Illuminate\Support\Facades\DB;
use stdClass;
use Throwable;

/**
 * Republishes every project whose live publication has TCF once `tcf:sync`
 * stored a new Global Vendor List, so the list in use is always the current
 * or the penultimate one (controls catalogue tech 6 and 7, decision 0023).
 *
 * Only the TCF part of the live publication is compiled again, with the
 * vendors and country it was published with: the project's unpublished
 * edits stay unpublished, which is why no client approves it. The history
 * shows it as a system publication. Visitors are asked again only when the
 * policy version changed (Compiled::scopeChangedFrom). A request waiting
 * for approval gets the new list's TCF part as well, so approving it later
 * does not bring the older list back. Each project runs in its own team,
 * and a new version is written, never an old one changed, so consent
 * records keep pointing at what their visitors were asked.
 */
final readonly class RepublishTcfProjects
{
    public function __construct(
        private CompileTcf $compile,
        private WritePublication $write,
        private CurrentTeam $team,
    ) {}

    /**
     * @return array{published: array<int, string>, skipped: array<string, string>} project keys, and per skipped key the translation key or error that stopped it
     */
    public function execute(): array
    {
        $result = ['published' => [], 'skipped' => []];

        // A project that ever had TCF has a settings row, even if it is off now.
        $settings = TcfSetting::query()->withoutTeamScope()->orderBy('id')->get(['team_id', 'project_id']);

        foreach ($settings as $setting) {
            $this->team->run($setting->team_id, function () use ($setting, &$result): void {
                $project = Project::query()->with(['livePublication', 'pendingPublication'])->find($setting->project_id);
                $live = $project?->livePublication;
                if ($project === null || $live === null || ! isset($live->config->tcf)) {
                    return;
                }

                try {
                    $problem = DB::transaction(fn (): ?string => $this->republish($project, $live, $project->pendingPublication));
                } catch (Throwable $error) {
                    report($error);
                    $problem = $error->getMessage();
                }

                if ($problem === null) {
                    $result['published'][] = $project->key;
                } else {
                    $result['skipped'][$project->key] = $problem;
                }
            });
        }

        return $result;
    }

    /** Null once written, else what blocks it. */
    private function republish(Project $project, Publication $live, ?Publication $pending): ?string
    {
        $tcf = $this->compile->refresh($live->config);
        if (! $tcf instanceof CompiledTcf) {
            return $tcf ?? 'projects.tcf.off';
        }

        $compiled = self::withTcf($live, $tcf);
        $publication = new Publication([
            'project_id' => $project->id,
            'status' => PublicationStatus::Pending,
            'config' => $compiled->config,
            'locales' => $compiled->locales,
            'scope' => $compiled->scope,
        ]);
        $publication->team_id = $project->team_id;
        $publication->system = SystemPublication::VendorList;
        $this->write->execute($project, $publication, $compiled);

        if ($pending !== null && isset($pending->config->tcf)) {
            $refreshed = $this->compile->refresh($pending->config);
            if ($refreshed instanceof CompiledTcf) {
                $request = self::withTcf($pending, $refreshed);
                $pending->config = $request->config;
                $pending->locales = $request->locales;
                $pending->scope = $request->scope;
                $pending->save();
            }
        }

        return null;
    }

    /**
     * The publication's files with their TCF part replaced: the TCF config,
     * the services' vendors (a vendor that left the list leaves its
     * services, which then wait for their category), and the TCF texts of
     * every locale file.
     */
    private static function withTcf(Publication $publication, CompiledTcf $tcf): Compiled
    {
        $config = Compiled::object($publication->config);
        $config->tcf = Compiled::object($tcf->config);
        $scope = [...$publication->scope, 'tcf' => $tcf->scope()];

        /** @var stdClass $service */
        foreach ($config->services as $service) {
            if (! $tcf->hasVendor($service->tcfVendor)) {
                $service->tcfVendor = null;
                // Without its vendor it waits for its category again (CompileProject).
                if (isset($service->load)) {
                    unset($service->load);
                    $scope['services'][$service->key] = $service->category;
                }
            }
        }

        $locales = Compiled::object($publication->locales);
        /** @var stdClass $file */
        foreach ((array) $locales as $locale => $file) {
            $file->tcf = Compiled::object($tcf->locales[$locale]);
        }

        return new Compiled($config, $locales, $scope, []);
    }
}
