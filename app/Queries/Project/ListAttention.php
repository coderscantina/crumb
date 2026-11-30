<?php

declare(strict_types=1);

namespace App\Queries\Project;

use App\Data\AttentionIssueData;
use App\Data\ListProjectsArgs;
use App\Data\ProjectAttentionData;
use App\Data\TranslationSummaryData;
use App\Enums\AttentionType;
use App\Enums\ScanStatus;
use App\Models\Category;
use App\Models\InstallCheck;
use App\Models\Project;
use App\Models\Publication;
use App\Queries\Concerns\NarrowsToClient;
use App\Support\Translations;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * The projects that need someone, and why: scan violations, a banner missing
 * from a domain, a failed scan, a publish waiting for the client, changes
 * that are not live, a project never published, a live project never
 * scanned or not for two weeks, and languages nobody has checked. Every
 * client's, or one client's; the most urgent first. A project with nothing
 * to do is not listed.
 *
 * @extends Query<ListProjectsArgs>
 */
#[ReactiveQuery('projects.attention', result: ProjectAttentionData::class, list: true)]
final class ListAttention extends Query
{
    use NarrowsToClient;

    /** Scans run weekly, so one older than this has missed its turn. */
    public const int STALE_SCAN_DAYS = 14;

    public static function args(): string
    {
        return ListProjectsArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('viewAny', Project::class);
        $this->authorizeClient($user, $args->clientId);
    }

    /**
     * @return array<int, ProjectAttentionData>
     */
    public function handle(Data $args): array
    {
        $projects = Project::query()
            ->production()
            ->when($args->clientId !== null, fn ($query) => $query->where('client_id', $args->clientId))
            ->with(['client', 'livePublication', 'pendingPublication', 'installCheck', 'lastScan', 'categories', 'services.category', 'tcfSetting'])
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $unchecked = $this->uncheckedLocales(array_values(array_unique(array_merge(...$projects->pluck('locales')->values()->all()))));

        return $projects
            ->map(fn (Project $project): ProjectAttentionData => new ProjectAttentionData(
                projectId: $project->id,
                projectName: $project->name,
                clientName: $project->client->name,
                issues: $this->issues($project, $unchecked),
            ))
            ->filter(fn (ProjectAttentionData $project): bool => $project->issues !== [])
            // Stable, so projects with the same first reason stay in name order.
            ->sortBy(fn (ProjectAttentionData $project): int => $project->issues[0]->type->rank())
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string>  $unchecked
     * @return array<int, AttentionIssueData>
     */
    private function issues(Project $project, array $unchecked): array
    {
        $live = $project->livePublication;
        $scan = $project->lastScan;
        $issues = [];

        if ($scan?->status === ScanStatus::Done && $scan->violations > 0) {
            $issues[] = new AttentionIssueData(AttentionType::Violations, $scan->violations, $scan->finished_at?->toIso8601String());
        }

        $missing = count(array_filter($project->installCheck->results ?? [], fn (array $result): bool => $result['status'] !== InstallCheck::FOUND));
        if ($missing > 0) {
            $issues[] = new AttentionIssueData(AttentionType::Install, $missing, $project->installCheck?->checked_at->toIso8601String());
        }

        if ($scan?->status === ScanStatus::Failed) {
            $issues[] = new AttentionIssueData(AttentionType::ScanFailed, at: $scan->finished_at?->toIso8601String());
        }

        if ($project->pendingPublication !== null) {
            $issues[] = new AttentionIssueData(AttentionType::Approval, at: $project->pendingPublication->created_at?->toIso8601String());
        } elseif ($live === null) {
            $issues[] = new AttentionIssueData(AttentionType::Draft);
        } elseif ($this->changedSince($project, $live)) {
            $issues[] = new AttentionIssueData(AttentionType::Unpublished, at: $this->lastChange($project)?->toIso8601String());
        }

        if ($live !== null && $scan === null) {
            $issues[] = new AttentionIssueData(AttentionType::ScanMissing);
        } elseif ($live !== null && $scan->status === ScanStatus::Done && $scan->finished_at?->lessThan(now()->subDays(self::STALE_SCAN_DAYS))) {
            $issues[] = new AttentionIssueData(AttentionType::ScanStale, at: $scan->finished_at->toIso8601String());
        }

        $texts = count(array_intersect($project->locales, $unchecked));
        if ($texts > 0) {
            $issues[] = new AttentionIssueData(AttentionType::Texts, $texts);
        }

        return $issues;
    }

    /**
     * Whether the project moved on from its live version: something was
     * edited after that version was compiled, or its categories and services
     * are no longer the ones it holds (a removal leaves no later timestamp).
     */
    private function changedSince(Project $project, Publication $live): bool
    {
        $compiled = $live->created_at;

        if ($compiled === null || $this->lastChange($project)?->greaterThan($compiled)) {
            return true;
        }

        $services = $project->services->mapWithKeys(fn ($service): array => [$service->key => $service->category->key])->all();
        $published = $live->scope['services'];
        ksort($services);
        ksort($published);

        return $services !== $published
            || $project->categories->pluck('key')->sort()->values()->all() !== collect($live->scope['categories'])->sort()->values()->all();
    }

    /** The last edit of anything that goes into the banner. */
    private function lastChange(Project $project): ?CarbonInterface
    {
        return collect([$project->updated_at, $project->tcfSetting?->updated_at])
            ->merge($project->categories->map(fn (Category $category): ?CarbonInterface => $category->updated_at))
            ->merge($project->services->pluck('updated_at'))
            ->filter()
            ->max();
    }

    /**
     * Of the given locales, the translations with texts a model drafted and
     * no person checked, or whose source changed since (decision 0009).
     *
     * @param  array<int, string>  $locales
     * @return array<int, string>
     */
    private function uncheckedLocales(array $locales): array
    {
        $translations = app(Translations::class);

        return collect($locales)
            ->filter(fn (string $locale): bool => $translations->isTranslation($locale))
            ->filter(function (string $locale): bool {
                $summary = TranslationSummaryData::of($locale);

                return $summary->drafts + $summary->stale > 0;
            })
            ->values()
            ->all();
    }
}
