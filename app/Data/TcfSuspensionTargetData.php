<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A project with TCF on, of any team, that the operator can suspend, alone or with its team. */
#[TypeScript]
final class TcfSuspensionTargetData extends Data
{
    /**
     * @param  array<int, string>  $domains
     */
    public function __construct(
        public string $projectId,
        public string $projectName,
        public array $domains,
        public string $teamId,
        public string $teamName,
    ) {}
}
