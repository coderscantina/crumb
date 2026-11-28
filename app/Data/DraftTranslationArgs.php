<?php

declare(strict_types=1);

namespace App\Data;

use App\Support\Translations;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * What `translations.draft` takes: one of the 22 translations and the text
 * paths to draft in it.
 */
#[TypeScript]
final class DraftTranslationArgs extends Data
{
    /**
     * @param  array<int, string>  $paths
     */
    public function __construct(
        public string $locale,
        public array $paths,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        $translations = app(Translations::class);

        return [
            'locale' => ['required', 'string', Rule::in(array_values(array_filter(Translations::LOCALES, $translations->isTranslation(...))))],
            'paths' => ['required', 'array', 'min:1'],
            'paths.*' => ['string', 'distinct', Rule::in($translations->paths())],
        ];
    }
}
