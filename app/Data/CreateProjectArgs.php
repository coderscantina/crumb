<?php

declare(strict_types=1);

namespace App\Data;

use App\Rules\BoundedString;
use App\Rules\Domain;
use App\Rules\ShippedLocale;
use Spatie\LaravelData\Attributes\Validation\Rule;
use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The arguments `projects.create` takes. Every shipped locale starts
 * available, unless the project starts from `sourceId`: then it copies
 * every section of that project's settings, its links only with
 * `copyLinks`.
 */
#[TypeScript]
final class CreateProjectArgs extends Data
{
    /**
     * @param  array<int, string>  $domains
     */
    public function __construct(
        #[Ulid]
        public string $clientId,
        #[Rule(new BoundedString(1, 128))]
        public string $name,
        public array $domains,
        public string $defaultLocale,
        #[Ulid]
        public ?string $sourceId = null,
        public bool $copyLinks = false,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'domains' => ['present', 'array', 'max:50'],
            'domains.*' => ['string', 'distinct', new Domain],
            'defaultLocale' => ['required', 'string', new ShippedLocale],
        ];
    }
}
