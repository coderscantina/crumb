<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The arguments `managedScripts.create` takes: a script template and the
 * project's values for its parameters. The mutation checks the values
 * against the template's patterns.
 */
#[TypeScript]
final class CreateManagedScriptArgs extends Data
{
    /**
     * @param  array<string, string>  $parameters
     */
    public function __construct(
        #[Ulid]
        public string $projectId,
        public string $template,
        public array $parameters,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'template' => ['required', 'string', 'max:64'],
            'parameters' => ['present', 'array', 'max:10'],
            'parameters.*' => ['string', 'max:2048'],
        ];
    }
}
