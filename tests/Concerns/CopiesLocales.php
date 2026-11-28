<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Support\LocaleSources;
use Illuminate\Support\Facades\File;

/**
 * Points the locale sources at a copy of locales/, so a test can change and
 * write them without touching the shipped files.
 */
trait CopiesLocales
{
    protected string $locales;

    protected function copyLocales(): void
    {
        $this->locales = sys_get_temp_dir().'/crumb-locales-'.bin2hex(random_bytes(6));
        File::copyDirectory(base_path('locales'), $this->locales);
        config(['crumb.locales_path' => $this->locales]);
        $this->app->forgetInstance(LocaleSources::class);

        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->locales));
    }

    /**
     * Changes one text in a locale file on disk and drops the cached sources.
     */
    protected function changeText(string $locale, string $path, string $text): void
    {
        $file = "{$this->locales}/{$locale}.json";
        /** @var array<string, mixed> $source */
        $source = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $node = &$source;
        foreach (explode('.', $path) as $part) {
            $node = &$node[$part];
        }
        $node = $text;
        unset($node);
        file_put_contents($file, json_encode($source, JSON_THROW_ON_ERROR));
        $this->app->forgetInstance(LocaleSources::class);
    }
}
