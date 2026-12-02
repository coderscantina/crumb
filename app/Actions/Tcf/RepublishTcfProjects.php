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
use App\Models\TcfVendorList;
use App\Support\CurrentTeam;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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
 *
 * A new list keeps the runtime the live version was published with, the one
 * validated under its CMP version, unless the operator raised
 * CRUMB_TCF_CMP_VERSION since: then the installed runtime ships and the
 * history says so (SystemPublication::CmpVersion). An upgrade of crumb
 * therefore never reaches visitors with the next list by itself. On purpose
 * (`tcf:republish`, for an urgent fix) the installed runtime always ships.
 *
 * Without purpose only projects whose live version uses an older list than
 * the stored one are republished, so `tcf:sync` can run it on every pass:
 * a project that failed once is tried again on the next run, even when the
 * list did not change in between.
 */
final readonly class RepublishTcfProjects
{
    /** Why a project cannot keep its runtime: the live project file is not on the publish disk. */
    public const string RUNTIME_GONE = 'The live project file is gone, so the runtime it was published with is unknown. Raise CRUMB_TCF_CMP_VERSION or run tcf:republish to publish the installed one.';

    public function __construct(
        private CompileTcf $compile,
        private WritePublication $write,
        private CurrentTeam $team,
    ) {}

    /**
     * @param  bool  $onPurpose  the operator's republish: the installed runtime for every project
     * @param  bool  $dryRun  write nothing, answer what would be written
     * @return array{published: array<int, string>, installed: array<int, string>, skipped: array<string, string>} project keys published (in a dry run: that would be), those of them with the installed runtime, and per skipped key the translation key or error that stopped it
     */
    public function execute(bool $onPurpose = false, bool $dryRun = false): array
    {
        $result = ['published' => [], 'installed' => [], 'skipped' => []];

        // A project that ever had TCF has a settings row, even if it is off now.
        $settings = TcfSetting::query()->withoutTeamScope()->orderBy('id')->get(['team_id', 'project_id']);
        $current = $onPurpose ? null : TcfVendorList::latest()?->version;

        foreach ($settings as $setting) {
            $this->team->run($setting->team_id, function () use ($setting, $onPurpose, $dryRun, $current, &$result): void {
                $project = Project::query()->with(['livePublication', 'pendingPublication'])->find($setting->project_id);
                $live = $project?->livePublication;
                if ($project === null || $live === null || ! isset($live->config->tcf)) {
                    return;
                }
                if ($current !== null && (int) ($live->config->tcf->gvlVersion ?? 0) >= $current) {
                    return;
                }

                $installed = $onPurpose || (int) config('crumb.tcf.cmp_version') !== (int) ($live->config->tcf->cmpVersion ?? 0);
                try {
                    $problem = $dryRun
                        ? $this->problem($project, $live, $installed)
                        : DB::transaction(fn (): ?string => $this->republish($project, $live, $project->pendingPublication, $installed, $onPurpose));
                } catch (Throwable $error) {
                    report($error);
                    $problem = $error->getMessage();
                }

                if ($problem !== null) {
                    $result['skipped'][$project->key] = $problem;

                    return;
                }
                $result['published'][] = $project->key;
                if ($installed) {
                    $result['installed'][] = $project->key;
                }
            });
        }

        return $result;
    }

    /** What would block a republish, null when nothing does. */
    private function problem(Project $project, Publication $live, bool $installed): ?string
    {
        $tcf = $this->compile->refresh($live->config);
        if (! $tcf instanceof CompiledTcf) {
            return $tcf ?? 'projects.tcf.off';
        }

        return $installed || WritePublication::runtimeOf($project, (int) $live->config_version) !== null ? null : self::RUNTIME_GONE;
    }

    /** Null once written, else what blocks it. */
    private function republish(Project $project, Publication $live, ?Publication $pending, bool $installed, bool $onPurpose): ?string
    {
        $tcf = $this->compile->refresh($live->config);
        if (! $tcf instanceof CompiledTcf) {
            return $tcf ?? 'projects.tcf.off';
        }

        $runtime = $installed ? null : WritePublication::runtimeOf($project, (int) $live->config_version);
        if (! $installed && $runtime === null) {
            return self::RUNTIME_GONE;
        }

        $compiled = self::withTcf($live, $tcf);
        $publication = new Publication([
            'project_id' => $project->id,
            'status' => PublicationStatus::Pending,
            'config' => $compiled->config,
            'locales' => $compiled->locales,
            'scope' => $compiled->scope,
            'catalog' => $live->catalog,
        ]);
        $publication->team_id = $project->team_id;
        $system = match (true) {
            $onPurpose => SystemPublication::TcfRepublished,
            $installed => SystemPublication::CmpVersion,
            default => SystemPublication::VendorList,
        };
        $publication->system = $system;
        $this->write->execute($project, $publication, $compiled, $runtime);
        Log::info('TCF project republished', [
            'project' => $project->key,
            'team' => $project->team_id,
            'version' => $publication->config_version,
            'system' => $system->value,
            'runtime' => $installed ? 'installed' : 'kept',
            'cmpVersion' => $tcf->config['cmpVersion'],
            'gvlVersion' => $tcf->config['gvlVersion'],
        ]);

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
            // During a banner experiment variant b's files are `b/<locale>`, with the same TCF texts.
            $file->tcf = Compiled::object($tcf->locales[str_starts_with((string) $locale, 'b/') ? substr((string) $locale, 2) : $locale]);
        }

        return new Compiled($config, $locales, $scope, []);
    }
}
