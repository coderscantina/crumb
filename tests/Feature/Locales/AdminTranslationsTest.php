<?php

declare(strict_types=1);

namespace Tests\Feature\Locales;

use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The admin's server-side texts in lang/ (the Vue texts are checked by
 * tests/js/i18n/parity.test.ts). German has every file and key English has,
 * and nothing is left in English.
 */
final class AdminTranslationsTest extends TestCase
{
    /** Lines that read the same in both languages. */
    private const array SAME = [
        'exports.people.columns.name',
        'exports.people.columns.status',
        'exports.consent.columns.region',
        'exports.consent.columns.gpc',
        'exports.consent.columns.browser',
        'notifications.channels.sms',
        'validation.custom.attribute-name.rule-name',
    ];

    #[Test]
    public function german_has_every_line_english_has_and_none_left_in_english(): void
    {
        $files = fn (string $locale): array => array_map('basename', glob(lang_path("{$locale}/*.php")) ?: []);
        $this->assertSame($files('en'), $files('de'));

        foreach ($files('en') as $file) {
            $group = basename($file, '.php');
            $en = Arr::dot(require lang_path("en/{$file}"));
            $de = Arr::dot(require lang_path("de/{$file}"));

            $this->assertSame(array_keys($en), array_keys($de), "lang/de/{$file} has other keys than lang/en/{$file}");

            foreach ($en as $key => $line) {
                if ($line !== [] && ! in_array("{$group}.{$key}", self::SAME, true)) {
                    $this->assertNotSame($line, $de[$key], "lang/de/{$file}: {$key} is still English");
                }
            }
        }
    }
}
