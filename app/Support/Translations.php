<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\TranslationState;
use RuntimeException;

/**
 * The 25 translations of the DE and EN source texts, one text per path
 * (`banner.title`, `categories.analytics.name`, `services.youtube.description`).
 *
 * Each translated text records the source revision it was made from: a hash
 * of the DE and EN text at its path. When either changes, the revision no
 * longer matches and the translation is stale until it is drafted or
 * checked again. Nothing stores the stale flag; it is always computed.
 *
 * @phpstan-type Entry array{path: string, de: string, en: string, text: string|null, state: TranslationState|null, stale: bool}
 */
final readonly class Translations
{
    /** The 24 official EU languages plus Norwegian, Turkish and Ukrainian (0009), `$defs/Locale` in docs/contracts/schema.v1.json. */
    public const array LOCALES = [
        'bg', 'cs', 'da', 'de', 'el', 'en', 'es', 'et', 'fi', 'fr', 'ga', 'hr', 'hu', 'it',
        'lt', 'lv', 'mt', 'nl', 'no', 'pl', 'pt', 'ro', 'sk', 'sl', 'sv', 'tr', 'uk',
    ];

    /** The source texts, reviewed by a lawyer and changed only with Mike's approval. */
    public const array SOURCES = ['de', 'en'];

    public function __construct(private LocaleSources $sources) {}

    public function isTranslation(string $locale): bool
    {
        return $this->sources->has($locale) && ! in_array($locale, self::SOURCES, true);
    }

    /** Whether a lawyer reviewed the locale's texts. */
    public function reviewed(string $locale): bool
    {
        return $this->sources->get($locale)['reviewed'];
    }

    /**
     * Every path a locale carries, in file order. The English source defines them.
     *
     * @return array<int, string>
     */
    public function paths(): array
    {
        return array_keys($this->texts('en'));
    }

    /**
     * A locale's texts by path.
     *
     * @return array<string, string>
     */
    public function texts(string $locale): array
    {
        return self::flatten($this->sources->get($locale));
    }

    /** The revision of the source at a path: changes whenever its DE or EN text does. */
    public function revision(string $path): string
    {
        $de = $this->texts('de')[$path] ?? throw new RuntimeException("No source text at {$path}.");

        return self::hash($de, $this->texts('en')[$path] ?? '');
    }

    /**
     * Every path of a translation with both sources, its text and its review state.
     *
     * @return array<int, Entry>
     */
    public function entries(string $locale): array
    {
        $de = $this->texts('de');
        $en = $this->texts('en');
        $texts = $this->texts($locale);
        $review = $this->sources->get($locale)['review'] ?? [];

        return array_map(function (string $path) use ($de, $en, $texts, $review): array {
            $entry = $review[$path] ?? null;

            return [
                'path' => $path,
                'de' => $de[$path] ?? '',
                'en' => $en[$path],
                'text' => $texts[$path] ?? null,
                'state' => $entry !== null ? TranslationState::tryFrom($entry['state']) : null,
                'stale' => ! isset($texts[$path]) || $entry === null || $entry['revision'] !== self::hash($de[$path] ?? '', $en[$path]),
            ];
        }, $this->paths());
    }

    /**
     * Writes texts of a translation with their state and the current source
     * revision, leaving every other path as it was.
     *
     * @param  array<string, string>  $texts  by path
     */
    public function write(string $locale, array $texts, TranslationState $state): void
    {
        if (! $this->isTranslation($locale)) {
            throw new RuntimeException("{$locale} is not a translation.");
        }

        $file = $this->sources->get($locale);
        $review = $file['review'] ?? [];

        foreach ($texts as $path => $text) {
            self::set($file, $path, $text);
            $review[$path] = ['state' => $state->value, 'revision' => $this->revision($path)];
        }

        // Keep the review map in path order, so a diff of the file reads like the editor.
        $file['review'] = array_merge(array_intersect_key(array_flip($this->paths()), $review), $review);

        $this->sources->put($locale, $file);
    }

    public static function hash(string $de, string $en): string
    {
        return substr(hash('sha256', "{$de}\0{$en}"), 0, 12);
    }

    /**
     * The `{name}` placeholders a text uses, each once and sorted, so two
     * texts compare by the placeholders they carry. A text with plural forms
     * (`banner.serviceCount`) repeats `{count}` once per form, and locales
     * need different numbers of forms.
     *
     * @return array<int, string>
     */
    public static function placeholders(string $text): array
    {
        preg_match_all('/\{[A-Za-z]+\}/', $text, $matches);
        $found = array_values(array_unique($matches[0]));
        sort($found);

        return $found;
    }

    /**
     * @param  array<string, mixed>  $source
     * @return array<string, string>
     */
    private static function flatten(array $source): array
    {
        $texts = [];

        foreach (['banner', 'categories', 'services'] as $group) {
            foreach ((array) ($source[$group] ?? []) as $key => $value) {
                if (is_array($value)) {
                    foreach ($value as $field => $text) {
                        $texts["{$group}.{$key}.{$field}"] = (string) $text;
                    }
                } else {
                    $texts["{$group}.{$key}"] = (string) $value;
                }
            }
        }

        return $texts;
    }

    /**
     * @param  array<string, mixed>  $source
     */
    private static function set(array &$source, string $path, string $text): void
    {
        $node = &$source;

        foreach (explode('.', $path) as $part) {
            if (! is_array($node)) {
                throw new RuntimeException("No text at {$path}.");
            }
            $node = &$node[$part];
        }

        $node = $text;
    }
}
