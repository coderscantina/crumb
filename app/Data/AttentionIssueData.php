<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\AttentionType;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One reason a project needs someone. `count` is the number of violations,
 * of domains without the banner or of unchecked languages; `at` when the
 * approval was asked for, the project last changed or the last scan ended.
 */
#[TypeScript]
final class AttentionIssueData extends Data
{
    public function __construct(
        public AttentionType $type,
        public ?int $count = null,
        public ?string $at = null,
    ) {}
}
