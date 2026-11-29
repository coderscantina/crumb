<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Something that happened to a project: a version went live (`version`, and
 * `by` whoever asked for it) or a scan ended (`violations`, or `failed`).
 */
#[TypeScript]
final class ProjectActivityData extends Data
{
    public function __construct(
        public string $id,
        #[LiteralTypeScriptType("'publish' | 'scan'")]
        public string $type,
        public string $projectId,
        public string $projectName,
        public string $clientName,
        public string $at,
        public ?int $version = null,
        public ?string $by = null,
        public ?int $violations = null,
        public bool $failed = false,
    ) {}
}
