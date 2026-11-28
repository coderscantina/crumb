<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A project service and the GVL vendor it belongs to, if any. */
#[TypeScript]
final class TcfServiceData extends Data
{
    public function __construct(
        public string $id,
        public string $key,
        public string $name,
        public ?int $tcfVendor,
    ) {}
}
