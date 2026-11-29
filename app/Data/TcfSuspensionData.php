<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\TcfSuspension;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A TCF suspension as the operator sees it: the team, the project or null
 * for every project of the team, why, who and when. Load `team`, `project`
 * and `suspender` before mapping.
 */
#[TypeScript]
final class TcfSuspensionData extends Data
{
    public function __construct(
        public string $id,
        public string $teamId,
        public string $teamName,
        public ?string $projectId,
        public ?string $projectName,
        public string $reason,
        public ?string $suspendedBy,
        public string $suspendedAt,
        public ?string $liftedAt,
    ) {}

    public static function fromModel(TcfSuspension $suspension): self
    {
        return new self(
            id: $suspension->id,
            teamId: $suspension->team_id,
            teamName: $suspension->team->name,
            projectId: $suspension->project_id,
            projectName: $suspension->project?->name,
            reason: $suspension->reason,
            suspendedBy: $suspension->suspender?->name,
            suspendedAt: $suspension->created_at?->toIso8601String() ?? '',
            liftedAt: $suspension->lifted_at?->toIso8601String(),
        );
    }
}
