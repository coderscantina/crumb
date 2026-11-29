<?php

declare(strict_types=1);

namespace Tests\Feature\Locales;

use App\Console\Commands\LocalesCheckCommand;
use App\Enums\TranslationState;
use App\Support\Translations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\CopiesLocales;
use Tests\TestCase;

/**
 * Each translated text records the revision of the DE and EN source it was
 * made from. A source change makes exactly the translations of that text
 * stale, and the check keeps every locale complete, for the banner texts
 * and the TCF labels alike.
 */
#[CoversClass(Translations::class)]
#[CoversClass(LocalesCheckCommand::class)]
final class StaleTranslationsTest extends TestCase
{
    use CopiesLocales;

    #[Test]
    public function the_shipped_locales_pass_the_check_with_nothing_stale(): void
    {
        $this->artisan('locales:check')
            ->expectsOutputToContain('27 locales, '.count(app(Translations::class)->paths()).' texts each')
            ->expectsOutputToContain('TCF labels: 27 locales, 28 labels each')
            ->doesntExpectOutputToContain('stale')
            ->assertSuccessful();
    }

    #[Test]
    public function changing_a_de_source_text_marks_its_translations_stale_and_nothing_else(): void
    {
        $this->copyLocales();
        $this->changeText('de', 'banner.rejectAll', 'Alles ablehnen');
        $translations = app(Translations::class);

        foreach (array_diff(Translations::LOCALES, Translations::SOURCES) as $locale) {
            $stale = array_column(array_filter($translations->entries($locale), fn (array $entry): bool => $entry['stale']), 'path');
            $this->assertSame(['banner.rejectAll'], $stale, $locale);
        }

        $this->artisan('locales:check')
            ->expectsOutputToContain('fr: 1 stale: banner.rejectAll')
            ->assertSuccessful();
    }

    #[Test]
    public function writing_a_text_records_its_state_and_the_current_source_revision(): void
    {
        $this->copyLocales();
        $this->changeText('en', 'categories.analytics.name', 'Statistics');
        $translations = app(Translations::class);

        $translations->write('fr', ['categories.analytics.name' => 'Statistiques'], TranslationState::Checked);

        $entry = collect(app(Translations::class)->entries('fr'))->firstWhere('path', 'categories.analytics.name');
        $this->assertNotNull($entry);
        $this->assertSame(TranslationState::Checked, $entry['state']);
        $this->assertFalse($entry['stale']);
        $this->artisan('locales:check')
            ->expectsOutputToContain('es: 1 stale: categories.analytics.name')
            ->doesntExpectOutputToContain('fr: 1 stale')
            ->assertSuccessful();
    }

    #[Test]
    public function the_check_fails_on_a_missing_text_or_a_lost_placeholder(): void
    {
        $this->copyLocales();
        $this->changeText('hu', 'banner.placeholder', 'Ez a tartalom le van tiltva.');
        $file = "{$this->locales}/sv.json";
        $sv = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        unset($sv['banner']['imprint']);
        file_put_contents($file, json_encode($sv, JSON_THROW_ON_ERROR));

        $this->artisan('locales:check')
            ->expectsOutputToContain('hu: banner.placeholder has other placeholders than en')
            ->expectsOutputToContain('sv: other texts than en: missing banner.imprint')
            ->assertFailed();
    }

    #[Test]
    public function the_check_covers_the_tcf_labels_like_the_banner_texts(): void
    {
        $this->copyLocales();
        $this->changeText('tcf/en', 'labels.vendors', 'Vendors');
        $this->changeText('tcf/hu', 'labels.intro', 'Mi és partnereink sütiket használunk.');
        unlink("{$this->locales}/tcf/mt.json");

        $this->artisan('locales:check')
            ->expectsOutputToContain('tcf/locales: missing mt')
            ->expectsOutputToContain('tcf/hu: labels.intro has other placeholders than en')
            ->expectsOutputToContain('tcf/fr: 1 stale: labels.vendors')
            ->assertFailed();
    }
}
