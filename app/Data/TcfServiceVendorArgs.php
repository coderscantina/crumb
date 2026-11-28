<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One service of the project and the GVL vendor it belongs to, or null. */
#[TypeScript]
final class TcfServiceVendorArgs extends Data
{
    public function __construct(
        #[Ulid]
        public string $id,
        #[Min(1)]
        public ?int $tcfVendor,
    ) {}
}
