<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\Team;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A team as the team switcher shows it. */
#[TypeScript]
final class TeamData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
    ) {}

    public static function fromModel(Team $team): self
    {
        return new self(id: $team->id, name: $team->name);
    }
}
