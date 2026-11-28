<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Attributes\Validation\Uuid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A consent ID a visitor quoted, looked up across the team or, for a
 * client's person, across their client's projects.
 */
#[TypeScript]
final class LookupConsentRecordArgs extends Data
{
    public function __construct(
        #[Uuid]
        public string $consentId,
        #[Ulid]
        public ?string $clientId = null,
    ) {}
}
