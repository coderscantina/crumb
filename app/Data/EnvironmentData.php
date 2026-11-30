<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\Project;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One environment of a project for the switch: production has no name (0026). */
#[TypeScript]
final class EnvironmentData extends Data
{
    public function __construct(
        public string $id,
        public ?string $name,
    ) {}

    public static function fromModel(Project $project): self
    {
        return new self($project->id, $project->environment);
    }
}
