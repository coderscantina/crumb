<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The DPA step: the current version's text for the signed-in person's team,
 * whether the team has accepted it, and whether this person may.
 */
#[TypeScript]
class DpaData extends Data
{
    public function __construct(
        public string $version,
        public string $text,
        public string $team,
        public bool $accepted,
        public ?string $acceptedAt,
        public bool $canAccept,
    ) {}
}
