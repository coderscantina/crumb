<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * How far a team is with its first banner. `projectId` is the project the
 * next step is done in, the first one that is live or else the first one;
 * `pointerUrl` is the file its site embeds.
 */
#[TypeScript]
final class OnboardingData extends Data
{
    public function __construct(
        public int $clients,
        public int $projects,
        public ?string $projectId,
        public ?string $pointerUrl,
        /** A project has a live version. */
        public bool $published,
        /** The install check found the snippet on a domain. */
        public bool $installed,
        /** The statistics hold a visitor's choice. */
        public bool $consented,
    ) {}
}
