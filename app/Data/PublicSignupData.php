<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\Signup;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What the token-gated signup page may see. */
#[TypeScript]
class PublicSignupData extends Data
{
    public function __construct(
        public string $id,
        public string $email,
        public ?string $name,
        public ?string $agency,
        public string $expiresAt,
        public bool $accountExists,
    ) {}

    public static function fromModel(Signup $signup, bool $accountExists): self
    {
        return new self(
            id: $signup->id,
            email: $signup->email,
            name: $signup->name,
            agency: $signup->agency,
            expiresAt: $signup->expires_at?->toIso8601String() ?? '',
            accountExists: $accountExists,
        );
    }
}
