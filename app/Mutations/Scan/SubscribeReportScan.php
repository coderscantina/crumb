<?php

declare(strict_types=1);

namespace App\Mutations\Scan;

use App\Data\ReportSubscriptionData;
use App\Data\SubscribeReportScanArgs;
use App\Enums\ScanReportScope;
use App\Models\Project;
use App\Models\ScanReportSubscription;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Sets which weekly scan report the signed-in person gets for a project:
 * none, this project's, or every project of its client. The choice
 * replaces both the project's and the client's subscription, so "none"
 * also ends a client-wide one. Anyone who sees the project may opt in.
 *
 * @extends Mutation<SubscribeReportScanArgs>
 */
#[ReactiveMutation('scans.subscribeReport', result: ReportSubscriptionData::class)]
final class SubscribeReportScan extends Mutation
{
    public static function args(): string
    {
        return SubscribeReportScanArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('view', Project::query()->findOrFail($args->projectId));
    }

    public function handle(Data $args): ReportSubscriptionData
    {
        $project = Project::query()->with('client')->findOrFail($args->projectId);
        $user = (string) Auth::id();

        ScanReportSubscription::query()
            ->where('user_id', $user)
            ->where(fn ($query) => $query->where('project_id', $project->id)->orWhere('client_id', $project->client_id))
            ->get()
            ->each(fn (ScanReportSubscription $subscription) => $subscription->delete());

        match ($args->scope) {
            ScanReportScope::Project => ScanReportSubscription::query()->create(['user_id' => $user, 'project_id' => $project->id]),
            ScanReportScope::Client => ScanReportSubscription::query()->create(['user_id' => $user, 'client_id' => $project->client_id]),
            ScanReportScope::None => null,
        };

        return new ReportSubscriptionData(scope: $args->scope, clientName: $project->client->name);
    }
}
