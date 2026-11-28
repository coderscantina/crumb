<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A vendor of the Global Vendor List a project can select. */
#[TypeScript]
final class TcfVendorData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
    ) {}
}
