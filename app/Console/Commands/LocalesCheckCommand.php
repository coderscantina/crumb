<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\TranslationState;
use App\Support\LocaleSources;
use App\Support\Translations;
use Closure;
use Illuminate\Console\Command;

/**
 * Checks the shipped locale sources, the banner texts in locales/ and the
 * TCF labels in locales/tcf/: all 24 EU languages exist, every one carries
 * every text of the source with the same placeholders, and every translated
 * text has a review state and the source revision it was made from. Stale
 * translations are listed but pass: a source change makes them stale on
 * purpose, and a new draft or a person's check is what fixes them.
 * Runs in bin/gate.
 */
final class LocalesCheckCommand extends Command
{
    protected $signature = 'locales:check';

    protected $description = 'Check that every locale source has every text, placeholder and review entry';

    /** @var list<string> */
    private array $problems = [];

    /** @var array<string, list<string>> "<set><locale>" => stale paths */
    private array $stale = [];

    public function handle(LocaleSources $sources, Translations $translations): int
    {
        $banner = $this->check('', $sources->all(), $translations->texts(...));

        $tcf = self::tcfFiles();
        $labels = $this->check('tcf/', $tcf, fn (string $locale): array => self::labels($tcf[$locale]));

        foreach ($this->problems as $problem) {
            $this->components->error($problem);
        }

        foreach ($this->stale as $locale => $stalePaths) {
            $this->components->warn("{$locale}: ".count($stalePaths).' stale: '.implode(', ', $stalePaths));
        }

        if ($this->problems !== []) {
            return self::FAILURE;
        }

        $this->components->info("{$banner['locales']} locales, {$banner['texts']} texts each, every placeholder and review entry in place.");
        $this->components->info("TCF labels: {$labels['locales']} locales, {$labels['texts']} labels each, every placeholder and review entry in place.");

        return self::SUCCESS;
    }

    /**
     * Checks one set of locale files against its DE and EN source, collecting
     * problems and stale paths. Messages name the locale with the set's prefix.
     *
     * @param  array<string, array<string, mixed>>  $files  locale => decoded file
     * @param  Closure(string): array<string, string>  $texts  a locale's texts by path
     * @return array{locales: int, texts: int}
     */
    private function check(string $set, array $files, Closure $texts): array
    {
        $locales = array_keys($files);
        $missing = array_diff(Translations::LOCALES, $locales);
        $extra = array_diff($locales, Translations::LOCALES);

        if ($missing !== [] || $extra !== []) {
            $this->problems[] = "{$set}locales: missing ".(implode(', ', $missing) ?: 'none').', not an EU language '.(implode(', ', $extra) ?: 'none');
        }

        if (! isset($files['de'], $files['en'])) {
            $this->problems[] = "{$set}: the de and en sources are missing";

            return ['locales' => count($files), 'texts' => 0];
        }

        $de = $texts('de');
        $en = $texts('en');
        $paths = array_keys($en);

        foreach ($files as $locale => $file) {
            $name = "{$set}{$locale}";
            $localeTexts = $texts($locale);

            if (array_keys($localeTexts) !== $paths) {
                $this->problems[] = "{$name}: other texts than en: missing ".(implode(', ', array_diff($paths, array_keys($localeTexts))) ?: 'none').', extra '.(implode(', ', array_diff(array_keys($localeTexts), $paths)) ?: 'none');
            }

            foreach ($localeTexts as $path => $text) {
                if (trim($text) === '') {
                    $this->problems[] = "{$name}: {$path} is empty";
                } elseif (isset($en[$path]) && Translations::placeholders($text) !== Translations::placeholders($en[$path])) {
                    $this->problems[] = "{$name}: {$path} has other placeholders than en";
                }
            }

            /** @var array<string, array{state: string, revision: string}> $review */
            $review = is_array($file['review'] ?? null) ? $file['review'] : [];

            if (in_array($locale, Translations::SOURCES, true)) {
                if (isset($file['review'])) {
                    $this->problems[] = "{$name}: a source carries no review entries";
                }

                continue;
            }

            foreach ($review as $path => $entry) {
                if (! in_array($path, $paths, true)) {
                    $this->problems[] = "{$name}: review entry for unknown text {$path}";
                } elseif (TranslationState::tryFrom($entry['state']) === null || preg_match('/^[0-9a-f]{12}$/', $entry['revision']) !== 1) {
                    $this->problems[] = "{$name}: {$path} has an invalid review entry";
                }
            }

            foreach ($paths as $path) {
                if (! isset($review[$path])) {
                    $this->problems[] = "{$name}: {$path} has no review entry";
                } elseif ($review[$path]['revision'] !== Translations::hash($de[$path] ?? '', $en[$path])) {
                    $this->stale[$name][] = $path;
                }
            }
        }

        return ['locales' => count($files), 'texts' => count($paths)];
    }

    /**
     * The TCF label files, locales/tcf/<locale>.json, by locale.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function tcfFiles(): array
    {
        $files = [];

        foreach (glob(rtrim((string) config('crumb.locales_path'), '/').'/tcf/*.json') ?: [] as $file) {
            /** @var array<string, mixed> $source */
            $source = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            $files[(string) ($source['locale'] ?? basename($file, '.json'))] = $source;
        }

        ksort($files);

        return $files;
    }

    /**
     * A TCF file's labels by path (`labels.intro`).
     *
     * @param  array<string, mixed>  $file
     * @return array<string, string>
     */
    private static function labels(array $file): array
    {
        $texts = [];

        foreach ((array) ($file['labels'] ?? []) as $key => $text) {
            $texts["labels.{$key}"] = is_string($text) ? $text : '';
        }

        return $texts;
    }
}
