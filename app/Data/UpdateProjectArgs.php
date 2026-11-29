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
 * The arguments `projects.update` takes: the settings tab. The default
 * locale must be one of the project's locales; the cookie domain must be a
 * parent of one of its domains (checked in the mutation).
 */
#[TypeScript]
final class UpdateProjectArgs extends Data
{
    /**
     * @param  array<int, string>  $domains
     * @param  array<int, string>  $locales
     */
    public function __construct(
        #[Ulid]
        public string $id,
        public int $version,
        #[Rule(new BoundedString(1, 128))]
        public string $name,
        public array $domains,
        public string $defaultLocale,
        public array $locales,
        public ?string $privacyPolicyUrl = null,
        public ?string $imprintUrl = null,
        public ?string $cookieDomain = null,
        public bool $linkHandoff = false,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'domains' => ['present', 'array', 'max:50'],
            'domains.*' => ['string', 'distinct', new Domain],
            'locales' => ['required', 'array', 'min:1'],
            'locales.*' => ['string', 'distinct', new ShippedLocale],
            'defaultLocale' => ['required', 'string', 'in_array:locales.*'],
            'privacyPolicyUrl' => ['nullable', 'string', 'max:2048', 'url:http,https'],
            'imprintUrl' => ['nullable', 'string', 'max:2048', 'url:http,https'],
            'cookieDomain' => ['nullable', 'string', new Domain],
        ];
    }
}
