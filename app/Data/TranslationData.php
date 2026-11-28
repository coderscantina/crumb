<?php

declare(strict_types=1);

namespace App\Data;

use App\Support\Translations;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One of the 22 translations with every text, for the translation editor.
 * `editable` is false where the installation does not write its locale
 * files (crumb.locales_editable).
 */
#[TypeScript]
final class TranslationData extends Data
{
    /**
     * @param  array<int, TranslationEntryData>  $entries
     */
    public function __construct(
        public string $locale,
        public bool $reviewed,
        public bool $editable,
        #[DataCollectionOf(TranslationEntryData::class)]
        public array $entries,
    ) {}

    public static function of(string $locale): self
    {
        $translations = app(Translations::class);

        return new self(
            locale: $locale,
            reviewed: $translations->reviewed($locale),
            editable: (bool) config('crumb.locales_editable'),
            entries: array_map(fn (array $entry): TranslationEntryData => new TranslationEntryData(...$entry), $translations->entries($locale)),
        );
    }
}
