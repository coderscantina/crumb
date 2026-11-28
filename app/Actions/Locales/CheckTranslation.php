<?php

declare(strict_types=1);

namespace App\Actions\Locales;

use App\Enums\TranslationState;
use App\Support\Translations;
use Illuminate\Validation\ValidationException;

/**
 * Stores texts a person checked against the current source, as `checked`
 * with the current source revision. Sending a text unchanged confirms it.
 */
final readonly class CheckTranslation
{
    public function __construct(private Translations $translations) {}

    /**
     * @param  array<string, string>  $texts  by path
     *
     * @throws ValidationException
     */
    public function execute(string $locale, array $texts): void
    {
        $en = $this->translations->texts('en');
        $clean = [];

        foreach ($texts as $path => $text) {
            if (! isset($en[$path])) {
                throw ValidationException::withMessages(["texts.{$path}" => __('translations.unknown', ['path' => $path])]);
            }

            $expected = Translations::placeholders($en[$path]);

            if (Translations::placeholders($text) !== $expected) {
                throw ValidationException::withMessages(["texts.{$path}" => __('translations.placeholders', ['placeholders' => implode(' ', $expected)])]);
            }

            $clean[$path] = trim($text);
        }

        $this->translations->write($locale, $clean, TranslationState::Checked);
    }
}
