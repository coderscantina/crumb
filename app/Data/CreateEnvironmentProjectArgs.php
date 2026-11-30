<?php

declare(strict_types=1);

namespace App\Data;

use App\Rules\BoundedString;
use Spatie\LaravelData\Attributes\Validation\Rule;
use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The arguments `projects.createEnvironment` takes: the production project,
 * the test environment's name, and whether it starts as a copy of
 * production or empty (0026).
 */
#[TypeScript]
final class CreateEnvironmentProjectArgs extends Data
{
    public function __construct(
        #[Ulid]
        public string $projectId,
        #[Rule(new BoundedString(1, 32))]
        public string $name,
        public bool $copy,
    ) {}
}
