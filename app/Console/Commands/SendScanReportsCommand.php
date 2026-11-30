<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Scanning\FindingMatcher;
use App\Actions\Scanning\ScanReportLink;
use App\Enums\ScanStatus;
use App\Models\Project;
use App\Models\Scan;
use App\Models\ScanReportSubscription;
use App\Models\User;
use App\Notifications\ScanReportNotification;
use App\Support\CurrentTeam;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Sends the weekly scan report to everyone who asked for one: per person
 * and team, every project their subscriptions cover that they may still
 * see, with its latest finished scan and a signed link to its report.
 */
class SendScanReportsCommand extends Command
{
    protected $signature = 'scans:reports';

    protected $description = 'Email the weekly scan report to every person who asked for it';

    public function handle(CurrentTeam $current): int
    {
        $sent = 0;

        ScanReportSubscription::query()->withoutTeamScope()
            ->with('user')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (ScanReportSubscription $subscription): string => "{$subscription->team_id}|{$subscription->user_id}")
            ->each(function (Collection $subscriptions) use ($current, &$sent): void {
                $first = $subscriptions->first();
                $user = $first?->user;
                if (! $first instanceof ScanReportSubscription || ! $user instanceof User) {
                    return;
                }

                $projects = $current->run($first->team_id, fn (): array => $this->projects($user, $subscriptions));
                if ($projects !== []) {
                    $user->notify(new ScanReportNotification($projects));
                    $sent++;
                }
            });

        $this->components->info("Sent {$sent} weekly scan report(s).");

        return self::SUCCESS;
    }

    /**
     * @param  Collection<int, ScanReportSubscription>  $subscriptions
     * @return list<array{projectId: string, project: string, violations: int|null, finishedAt: string|null, url: string|null}>
     */
    private function projects(User $user, Collection $subscriptions): array
    {
        return Project::query()
            ->where(fn ($query) => $query
                ->whereIn('id', $subscriptions->pluck('project_id')->filter())
                ->orWhere(fn ($client) => $client->production()->whereIn('client_id', $subscriptions->pluck('client_id')->filter())))
            ->orderBy('name')
            ->get()
            ->filter(fn (Project $project): bool => Gate::forUser($user)->allows('view', $project))
            ->map(function (Project $project): array {
                $scan = Scan::query()->where('project_id', $project->id)->where('status', ScanStatus::Done)->orderByDesc('id')->with('findings')->first();
                $matcher = $scan === null ? null : FindingMatcher::for($project);

                return [
                    'projectId' => $project->id,
                    'project' => $project->name,
                    'violations' => $scan === null || $matcher === null ? null : $scan->findings->filter(fn ($finding): bool => $matcher->isViolation($finding))->count(),
                    'finishedAt' => $scan?->finished_at?->toIso8601String(),
                    'url' => $scan === null ? null : ScanReportLink::for($scan)['url'],
                ];
            })
            ->values()
            ->all();
    }
}
