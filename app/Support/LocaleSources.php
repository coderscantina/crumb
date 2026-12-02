<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Container\Attributes\Singleton;
use RuntimeException;

/**
 * The shipped banner texts in locales/<locale>.json (locales/README.md). A
 * locale is offered to projects once its file exists. Read once per process;
 * the files only change with a deploy, or when the translation editor
 * writes one on a maintainer's install (put()).
 *
 * @phpstan-type Source array{
 *     locale: string,
 *     reviewed: bool,
 *     status?: string,
 *     banner: array<string, string>,
 *     categories: array<string, array{name: string, description: string}>,
 *     services: array<string, array{description: string}>,
 *     review?: array<string, array{state: string, revision: string}>,
 * }
 */
#[Singleton]
final class LocaleSources
{
    /**
     * The banner texts every locale file carries, in LocaleFile order. The
     * last thirteen label the cookie information a privacy policy page embeds;
     * consentChange also names the settings button, cookieChoices and its
     * description head crumb's own cookies under the necessary category.
     */
    public const array BANNER_KEYS = [
        'title', 'description', 'acceptAll', 'rejectAll', 'settings', 'save', 'close',
        'placeholder', 'placeholderLoad', 'placeholderAllow', 'alwaysOn', 'serviceCount', 'language', 'gpc', 'privacyPolicy', 'imprint',
        'cookieName', 'cookieType', 'cookieRetention', 'cookieSession', 'cookiePersistent', 'cookieProvider',
        'consentId', 'consentDate', 'consentNone', 'consentAllowed', 'consentChange',
        'cookieChoices', 'cookieChoicesDescription',
    ];

    /** @var array<string, Source>|null */
    private ?array $sources = null;

    /**
     * @return array<int, string>
     */
    public function locales(): array
    {
        return array_keys($this->all());
    }

    public function has(string $locale): bool
    {
        return isset($this->all()[$locale]);
    }

    /**
     * @return Source
     */
    public function get(string $locale): array
    {
        return $this->all()[$locale] ?? throw new RuntimeException("No locale source for {$locale}.");
    }

    /**
     * Rewrites a locale's file, formatted as the repository keeps it.
     *
     * @param  Source  $source
     */
    public function put(string $locale, array $source): void
    {
        $json = json_encode($source, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        // json_encode indents by four spaces, oxfmt by two.
        $json = (string) preg_replace_callback('/^( {4})+/m', fn (array $indent): string => str_repeat('  ', intdiv(strlen($indent[0]), 4)), $json);

        file_put_contents(rtrim((string) config('crumb.locales_path'), '/')."/{$locale}.json", $json."\n", LOCK_EX);

        $this->sources = null;
    }

    /**
     * @return array<string, Source>
     */
    public function all(): array
    {
        if ($this->sources !== null) {
            return $this->sources;
        }

        $sources = [];

        foreach (glob(rtrim((string) config('crumb.locales_path'), '/').'/*.json') ?: [] as $file) {
            /** @var Source $source */
            $source = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            $sources[$source['locale']] = $source;
        }

        ksort($sources);

        return $this->sources = $sources;
    }
}
