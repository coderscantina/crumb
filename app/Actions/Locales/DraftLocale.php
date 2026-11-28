<?php

declare(strict_types=1);

namespace App\Actions\Locales;

use App\Enums\TranslationState;
use App\Models\User;
use App\Services\Ai\Exceptions\AiException;
use App\Services\Ai\Runtime\AiRunner;
use App\Support\Translations;
use Illuminate\Validation\ValidationException;

/**
 * Drafts every stale text of a translation with the `translations.draft` AI
 * action and stores what comes back as `ai-draft`, with the source revision
 * it was made from. A text the model got wrong (missing, empty, placeholders
 * changed) is dropped and stays stale. Texts that are current, checked or
 * not, are never sent.
 */
final readonly class DraftLocale
{
    public function __construct(
        private AiRunner $runner,
        private Translations $translations,
    ) {}

    /**
     * @return array<int, string> the paths drafted
     *
     * @throws AiException
     * @throws ValidationException
     */
    public function execute(User $user, string $locale): array
    {
        $stale = array_column(array_filter($this->translations->entries($locale), fn (array $entry): bool => $entry['stale']), 'path');

        if ($stale === []) {
            throw ValidationException::withMessages(['locale' => __('translations.nothingStale')]);
        }

        $answer = $this->runner->generateJson('translations.draft', ['locale' => $locale, 'paths' => $stale], $user);
        $en = $this->translations->texts('en');
        $drafts = [];

        foreach ($stale as $path) {
            $text = is_array($answer) ? ($answer[$path] ?? null) : null;

            if (is_string($text) && trim($text) !== '' && Translations::placeholders($text) === Translations::placeholders($en[$path])) {
                $drafts[$path] = trim($text);
            }
        }

        if ($drafts === []) {
            throw AiException::noResult();
        }

        $this->translations->write($locale, $drafts, TranslationState::AiDraft);

        return array_keys($drafts);
    }
}
