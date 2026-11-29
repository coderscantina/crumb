<?php

declare(strict_types=1);

namespace App\Queries\Scan;

use App\Data\ReportSubscriptionArgs;
use App\Data\ReportSubscriptionData;
use App\Enums\ScanReportScope;
use App\Models\Project;
use App\Models\ScanReportSubscription;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\Dep;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * Whether the caller gets the weekly scan report of a project: not at all,
 * for this project, or for every project of its client. A person asks
 * about themselves only.
 *
 * @extends Query<ReportSubscriptionArgs>
 */
#[ReactiveQuery('scans.reportSubscription', result: ReportSubscriptionData::class)]
final class ReportSubscriptionScan extends Query
{
    public static function args(): string
    {
        return ReportSubscriptionArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        if ($user->getAuthIdentifier() !== $args->userId) {
            throw new AuthorizationException;
        }

        $this->gate($user)->authorize('view', Project::query()->findOrFail($args->projectId));
    }

    /**
     * @return array<int, Dep>
     */
    public function reads(Data $args): array
    {
        return [Dep::eq('scan_report_subscriptions', 'user_id', $args->userId)];
    }

    public function handle(Data $args): ReportSubscriptionData
    {
        $project = Project::query()->with('client')->findOrFail($args->projectId);
        $mine = ScanReportSubscription::query()->where('user_id', $args->userId);

        $scope = match (true) {
            (clone $mine)->where('client_id', $project->client_id)->exists() => ScanReportScope::Client,
            (clone $mine)->where('project_id', $project->id)->exists() => ScanReportScope::Project,
            default => ScanReportScope::None,
        };

        return new ReportSubscriptionData(scope: $scope, clientName: $project->client->name);
    }
}
