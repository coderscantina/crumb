<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\TranslationState;
use App\Support\LocaleSources;
use App\Support\Translations;
use Illuminate\Console\Command;

/**
 * Checks the shipped locale sources: all 24 EU languages exist, every one
 * carries every text of the source with the same placeholders, and every
 * translated text has a review state and the source revision it was made
 * from. Stale translations are listed but pass: a source change makes them
 * stale on purpose, and the translation editor is where they get fixed.
 * Runs in bin/gate.
 */
final class LocalesCheckCommand extends Command
{
    protected $signature = 'locales:check';

    protected $description = 'Check that every locale source has every text, placeholder and review entry';

    public function handle(LocaleSources $sources, Translations $translations): int
    {
        $problems = [];
        $missing = array_diff(Translations::LOCALES, $sources->locales());
        $extra = array_diff($sources->locales(), Translations::LOCALES);

        if ($missing !== [] || $extra !== []) {
            $problems[] = 'locales: missing '.(implode(', ', $missing) ?: 'none').', not an EU language '.(implode(', ', $extra) ?: 'none');
        }

        if (! $sources->has('de') || ! $sources->has('en')) {
            $this->components->error('The de and en sources are missing.');

            return self::FAILURE;
        }

        $paths = $translations->paths();
        $en = $translations->texts('en');
        $stale = [];

        foreach ($sources->all() as $locale => $source) {
            $texts = $translations->texts($locale);

            if (array_keys($texts) !== $paths) {
                $problems[] = "{$locale}: other texts than en: missing ".(implode(', ', array_diff($paths, array_keys($texts))) ?: 'none').', extra '.(implode(', ', array_diff(array_keys($texts), $paths)) ?: 'none');
            }

            foreach ($texts as $path => $text) {
                if (trim($text) === '') {
                    $problems[] = "{$locale}: {$path} is empty";
                } elseif (isset($en[$path]) && Translations::placeholders($text) !== Translations::placeholders($en[$path])) {
                    $problems[] = "{$locale}: {$path} has other placeholders than en";
                }
            }

            if (! $translations->isTranslation($locale)) {
                if (isset($source['review'])) {
                    $problems[] = "{$locale}: a source carries no review entries";
                }

                continue;
            }

            foreach ($source['review'] ?? [] as $path => $entry) {
                if (! in_array($path, $paths, true)) {
                    $problems[] = "{$locale}: review entry for unknown text {$path}";
                } elseif (TranslationState::tryFrom($entry['state']) === null || preg_match('/^[0-9a-f]{12}$/', $entry['revision']) !== 1) {
                    $problems[] = "{$locale}: {$path} has an invalid review entry";
                }
            }

            foreach ($translations->entries($locale) as $entry) {
                if ($entry['state'] === null) {
                    $problems[] = "{$locale}: {$entry['path']} has no review entry";
                } elseif ($entry['stale']) {
                    $stale[$locale][] = $entry['path'];
                }
            }
        }

        foreach ($problems as $problem) {
            $this->components->error($problem);
        }

        foreach ($stale as $locale => $stalePaths) {
            $this->components->warn("{$locale}: ".count($stalePaths).' stale: '.implode(', ', $stalePaths));
        }

        if ($problems !== []) {
            return self::FAILURE;
        }

        $this->components->info(count($sources->locales()).' locales, '.count($paths).' texts each, every placeholder and review entry in place.');

        return self::SUCCESS;
    }
}
