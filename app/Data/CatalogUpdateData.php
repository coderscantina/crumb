<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A newer version of the catalogue entry a service was copied from.
 * `major` means it changes what visitors agree to and waits for a person;
 * `changes` is version => what it changed, oldest first, for the versions
 * after the service's own.
 */
#[TypeScript]
final class CatalogUpdateData extends Data
{
    /**
     * @param  array<string, string>  $changes
     */
    public function __construct(
        public string $version,
        public bool $major,
        public array $changes,
    ) {}
}
