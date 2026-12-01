<?php

declare(strict_types=1);

namespace App\Actions\Scanning;

use App\Enums\FindingType;
use App\Enums\ScanStatus;
use App\Models\Membership;
use App\Models\Project;
use App\Models\Scan;
use App\Models\ScanFinding;
use App\Models\User;
use App\Notifications\ScanViolationsNotification;
use App\Services\Auth\AuthorizationService;
use App\Support\CurrentTeam;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Stores a verified result: the result itself, one finding per cookie,
 * storage key and third-party host with what the Open Cookie Database knows
 * about it, and the violation count. crumb's own state (the `crumb` cookie
 * and storage key, `crumb-<key>` on a test environment) and requests to crumb's own hosts or the project's own
 * domains are never findings. Violations alert the agency's people.
 *
 * `$result` is a `$defs/ScanResult` already checked against the scan's job.
 */
final readonly class IngestScanResult
{
    /**
     * crumb's own state, which is never a finding (scanner protocol): the choice under `crumb`, or `crumb-<project key>`
     * on a test environment, and on TCF projects the TC string under `crumb-tcf`, `crumb-<project key>-tcf` on a test
     * environment.
     */
    public const string OWN_STATE = '/^crumb(-[a-z0-9]{6,32})?(-tcf)?$/';

    public function __construct(
        private OpenCookieDatabase $ocd,
        private CurrentTeam $team,
        private AuthorizationService $authorization,
    ) {}

    /**
     * @param  array{job: string, driver: string, startedAt: string, finishedAt: string, pages: array<int, array<string, mixed>>, errors: array<int, array{url: string|null, pass: string|null, message: string}>}  $result
     */
    public function execute(Scan $scan, array $result): void
    {
        $this->team->run($scan->team_id, function () use ($scan, $result): void {
            $project = $scan->project;
            $findings = $this->findings($project, $result['pages']);
            $matcher = FindingMatcher::for($project);

            DB::transaction(function () use ($scan, $result, $findings, $matcher): void {
                $scan->findings()->delete();
                $violations = 0;

                foreach ($findings as $attributes) {
                    $finding = new ScanFinding([...$attributes, 'scan_id' => $scan->id]);
                    $finding->team_id = $scan->team_id;
                    $finding->save();
                    $violations += $matcher->isViolation($finding) ? 1 : 0;
                }

                $scan->fill([
                    'status' => $result['pages'] === [] ? ScanStatus::Failed : ScanStatus::Done,
                    'finished_at' => now(),
                    'result' => $result,
                    'errors' => $result['errors'],
                    'violations' => $violations,
                ])->save();
            });

            if ($scan->violations > 0) {
                Notification::send($this->agencyPeople($scan), new ScanViolationsNotification($project->id, $project->name, $scan->id, $scan->violations));
            }
        });
    }

    /**
     * One finding per thing found, across pages and passes.
     *
     * @param  array<int, array<string, mixed>>  $pages
     * @return array<int, array<string, mixed>>
     */
    private function findings(Project $project, array $pages): array
    {
        $own = array_filter([
            parse_url(Project::publishUrl(), PHP_URL_HOST),
            parse_url((string) config('crumb.endpoint'), PHP_URL_HOST),
        ]);
        $firstParty = fn (string $host): bool => in_array($host, $own, true)
            || array_any($project->domains, fn (string $domain): bool => $host === $domain || str_ends_with($host, ".{$domain}"));

        $found = [];
        $add = function (FindingType $type, string $name, ?string $scope, array $page, array $details) use (&$found): void {
            $key = "{$type->value}|{$name}|{$scope}";
            $finding = $found[$key] ?? [
                'type' => $type, 'name' => $name, 'scope' => $scope,
                'before_consent' => false, 'after_consent' => false, 'pages' => [], 'details' => $details,
            ];
            $finding[$page['pass'] === 'no-consent' ? 'before_consent' : 'after_consent'] = true;
            $finding['pages'] = array_values(array_unique([...$finding['pages'], $page['url']]));
            if (isset($details['initiators'])) {
                $finding['details']['initiators'] = array_values(array_unique([...$finding['details']['initiators'] ?? [], ...$details['initiators']]));
            }
            $found[$key] = $finding;
        };

        foreach ($pages as $page) {
            foreach ($page['cookies'] as $cookie) {
                if (preg_match(self::OWN_STATE, $cookie['name']) !== 1) {
                    $add(FindingType::Cookie, $cookie['name'], $cookie['domain'], $page, [
                        'path' => $cookie['path'], 'lifetime' => $cookie['lifetime'], 'httpOnly' => $cookie['httpOnly'],
                        'secure' => $cookie['secure'], 'sameSite' => $cookie['sameSite'],
                    ]);
                }
            }
            foreach ($page['storage'] as $item) {
                if (preg_match(self::OWN_STATE, $item['key']) !== 1) {
                    $add(FindingType::Storage, $item['key'], $item['type'], $page, []);
                }
            }
            foreach ($page['requests'] as $request) {
                if (! $firstParty($request['host'])) {
                    $add(FindingType::Request, $request['host'], null, $page, ['initiators' => array_filter([$request['initiator']])]);
                }
            }
        }

        return array_map(fn (array $finding): array => [
            ...$finding,
            'ocd' => $finding['type'] === FindingType::Request ? null : $this->ocd->lookup($finding['name']),
        ], array_values($found));
    }

    /**
     * The team's own people who manage projects: not the client's people,
     * who see violations on the project instead.
     *
     * @return array<int, User>
     */
    private function agencyPeople(Scan $scan): array
    {
        return Membership::query()->withoutTeamScope()
            ->where('team_id', $scan->team_id)
            ->whereNull('client_id')
            ->with('user')
            ->get()
            ->map(fn (Membership $membership): ?User => $membership->user)
            ->filter(fn (?User $user): bool => $user !== null && $this->authorization->can($user, 'projects.manage', $scan->team_id))
            ->values()
            ->all();
    }
}
