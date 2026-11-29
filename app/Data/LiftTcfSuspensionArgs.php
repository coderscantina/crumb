<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The arguments `tcfSuspensions.lift` takes. */
#[TypeScript]
final class LiftTcfSuspensionArgs extends Data
{
    public function __construct(
        #[Ulid]
        public string $id,
    ) {}
}
