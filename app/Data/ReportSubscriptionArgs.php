<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A person's weekly report choice for one project; the person is always the caller. */
#[TypeScript]
final class ReportSubscriptionArgs extends Data
{
    public function __construct(
        #[Ulid]
        public string $projectId,
        #[Ulid]
        public string $userId,
    ) {}
}
