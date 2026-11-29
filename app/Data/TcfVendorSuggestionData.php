<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A vendor the TCF editor offers for a project, with the keys of the
 * services it belongs to and whether the last scan saw it on the site.
 */
#[TypeScript]
final class TcfVendorSuggestionData extends Data
{
    /**
     * @param  array<int, string>  $services
     */
    public function __construct(
        public int $id,
        public string $name,
        public array $services,
        public bool $found = false,
    ) {}
}
