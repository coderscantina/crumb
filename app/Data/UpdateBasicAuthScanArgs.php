<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\Validation\Rule;
use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The basic auth credentials a test environment's scans send to its own
 * domains. Both null removes them.
 */
#[TypeScript]
final class UpdateBasicAuthScanArgs extends Data
{
    public function __construct(
        #[Ulid]
        public string $projectId,
        #[Rule('required_with:password', 'nullable', 'string', 'max:128', 'not_regex:/:/')]
        public ?string $username,
        #[Rule('required_with:username', 'nullable', 'string', 'max:128')]
        public ?string $password,
    ) {}
}
