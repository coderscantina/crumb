<?php

declare(strict_types=1);

namespace App\Queries\Project;

use App\Actions\Projects\PromoteEnvironment;
use App\Actions\Publishing\DescribeChanges;
use App\Data\ProjectArgs;
use App\Data\PromoteReviewData;
use App\Data\PublicationData;
use App\Enums\PublicationStatus;
use App\Models\Project;
use App\Models\Publication;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * The promote review of a test environment: what production would publish
 * (PromoteEnvironment::preview) against what is live there, and what
 * production published since the environment was created or last promoted:
 * publishes requested after that, so a promote waiting for the client's
 * approval never lists itself.
 *
 * @extends Query<ProjectArgs>
 */
#[ReactiveQuery('projects.promoteReview', result: PromoteReviewData::class)]
final class PromoteReviewProject extends Query
{
    public function __construct(
        private readonly PromoteEnvironment $promote,
        private readonly DescribeChanges $describe,
    ) {}

    public static function args(): string
    {
        return ProjectArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $environment = Project::query()->findOrFail($args->projectId);
        $this->gate($user)->authorize('view', $environment);

        if (! $environment->isTest()) {
            throw new AuthorizationException;
        }
    }

    public function handle(Data $args): PromoteReviewData
    {
        $environment = Project::query()->findOrFail($args->projectId);
        $production = Project::query()->with('livePublication')->findOrFail($environment->parent_id);
        $live = $production->livePublication;
        $compiled = $this->promote->preview($environment, $production);
        $since = $environment->promoted_at ?? $environment->created_at ?? now();

        $published = fn () => Publication::query()
            ->where('project_id', $production->id)
            ->where('status', PublicationStatus::Published);
        // By request time: the promote's own publish may be approved later.
        $before = $published()->where('created_at', '<=', $since)->orderByDesc('config_version')->first();
        $after = $published()->where('created_at', '>', $since)->with(['requester', 'decider'])->orderByDesc('config_version')->get();

        return new PromoteReviewData(
            productionId: $production->id,
            changes: $live ? $this->describe->execute($live->config, $live->locales, $compiled->config, $compiled->locales, $live->catalog ?? [], $environment->catalogVersions()) : [],
            asksAgain: $live !== null && $compiled->scopeChangedFrom($live->scope),
            problems: $compiled->problems,
            unchanged: $live !== null && $this->describe->same($live->config, $live->locales, $compiled->config, $compiled->locales),
            since: $since->toIso8601String(),
            productionChanges: $before !== null && $live !== null && $after->isNotEmpty()
                ? $this->describe->execute($before->config, $before->locales, $live->config, $live->locales, $before->catalog ?? [], $live->catalog ?? [])
                : [],
            productionPublishes: PublicationData::collect($after->all()),
        );
    }
}
