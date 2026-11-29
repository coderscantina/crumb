<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The arguments `managedScripts.update` takes: new parameter values, and the
 * version the form read.
 */
#[TypeScript]
final class UpdateManagedScriptArgs extends Data
{
    /**
     * @param  array<string, string>  $parameters
     */
    public function __construct(
        #[Ulid]
        public string $id,
        public int $version,
        public array $parameters,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'parameters' => ['present', 'array', 'max:10'],
            'parameters.*' => ['string', 'max:2048'],
        ];
    }
}
