<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\TranslationState;
use App\Support\Translations;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Where one locale stands, for the list of all 24. A source (DE, EN) has no
 * counts: it is what the others are checked against.
 */
#[TypeScript]
final class TranslationSummaryData extends Data
{
    public function __construct(
        public string $locale,
        public bool $source,
        public bool $reviewed,
        public int $texts,
        public int $drafts,
        public int $checked,
        public int $stale,
    ) {}

    public static function of(string $locale): self
    {
        $translations = app(Translations::class);

        if (! $translations->isTranslation($locale)) {
            return new self($locale, true, $translations->reviewed($locale), count($translations->paths()), 0, 0, 0);
        }

        $entries = collect($translations->entries($locale));
        $current = $entries->reject(fn (array $entry): bool => $entry['stale']);

        return new self(
            locale: $locale,
            source: false,
            reviewed: $translations->reviewed($locale),
            texts: $entries->count(),
            drafts: $current->where('state', TranslationState::AiDraft)->count(),
            checked: $current->where('state', TranslationState::Checked)->count(),
            stale: $entries->count() - $current->count(),
        );
    }
}
