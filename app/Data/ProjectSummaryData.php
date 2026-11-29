<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\Project;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A row of the projects list. `isTemplate` marks the project new projects
 * of the team start from. Load `team`, `client`, `livePublication` and
 * `pendingPublication` before mapping.
 */
#[TypeScript]
final class ProjectSummaryData extends Data
{
    /** What fromModel() reads besides the row. */
    public const array WITH = ['team', 'client', 'livePublication', 'pendingPublication'];

    /**
     * @param  array<int, string>  $domains
     */
    public function __construct(
        public string $id,
        public string $key,
        public string $name,
        public string $clientId,
        public string $clientName,
        public array $domains,
        public ?int $liveVersion,
        public ?string $publishedAt,
        public bool $awaitingApproval,
        public bool $isTemplate,
    ) {}

    public static function fromModel(Project $project): self
    {
        return new self(
            id: $project->id,
            key: $project->key,
            name: $project->name,
            clientId: $project->client_id,
            clientName: $project->client->name,
            domains: $project->domains,
            liveVersion: $project->livePublication?->config_version,
            publishedAt: $project->livePublication?->published_at?->toIso8601String(),
            awaitingApproval: $project->pendingPublication !== null,
            isTemplate: $project->team->template_project_id === $project->id,
        );
    }
}
