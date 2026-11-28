<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** `$defs/ServiceCookie`: an exact name or a prefix ending in `*`; null days is a session cookie. */
#[TypeScript]
final class ServiceCookieData extends Data
{
    public function __construct(
        public string $name,
        public ?int $retentionDays,
    ) {}
}
