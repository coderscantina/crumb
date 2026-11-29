<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An invitation one of a client's people has not answered yet. */
#[TypeScript]
final class ClientInviteData extends Data
{
    public function __construct(
        public string $id,
        public string $email,
        public string $expiresAt,
        public bool $expired,
    ) {}
}
