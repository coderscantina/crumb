<?php

declare(strict_types=1);

namespace Tests\Feature\Locales;

use App\Actions\Locales\CheckTranslation;
use App\Actions\Locales\DraftLocale;
use App\Ai\Actions\DraftTranslation;
use App\Http\Controllers\Locales\TranslationController;
use App\Models\User;
use App\Services\Ai\Testing\FakeAiDriver;
use App\Support\Translations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\CopiesLocales;
use Tests\TestCase;

/**
 * The translation editor's endpoints. The shipped texts belong to the
 * platform, so only is_root reads or writes them: an owner of any team is
 * refused like everyone else. Writes go to a copy of locales/.
 */
#[CoversClass(TranslationController::class)]
#[CoversClass(CheckTranslation::class)]
#[CoversClass(DraftLocale::class)]
#[CoversClass(DraftTranslation::class)]
final class TranslationEditorTest extends TestCase
{
    use CopiesLocales;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->copyLocales();
        config(['crumb.locales_editable' => true]);
    }

    #[Test]
    public function root_sees_where_every_locale_stands(): void
    {
        $this->createAndActAs(User::factory()->root()->create(), 'owner');

        $list = $this->getJson('/api/translations')->assertOk()->json();

        $this->assertSame(Translations::LOCALES, array_column($list, 'locale'));
        $texts = count(app(Translations::class)->paths());
        $this->assertSame(['locale' => 'fr', 'source' => false, 'reviewed' => false, 'texts' => $texts, 'drafts' => $texts, 'checked' => 0, 'stale' => 0], $list[9]);
        $this->assertTrue($list[3]['source']);

        $this->getJson('/api/translations/fr')
            ->assertOk()
            ->assertJsonPath('editable', true)
            ->assertJsonPath('entries.0', [
                'path' => 'banner.title',
                'de' => 'Datenschutz-Einstellungen',
                'en' => 'Privacy settings',
                'text' => 'Paramètres de confidentialité',
                'state' => 'ai-draft',
                'stale' => false,
            ]);
        $this->getJson('/api/translations/de')->assertNotFound();
    }

    /**
     * @return array<string, array{0: string, 1: string, 2?: array<string, mixed>}>
     */
    public static function calls(): array
    {
        return [
            'list' => ['get', '/api/translations'],
            'show' => ['get', '/api/translations/fr'],
            'check' => ['put', '/api/translations/fr', ['texts' => ['banner.title' => 'Confidentialité']]],
            'draft' => ['post', '/api/translations/fr/draft'],
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[Test]
    #[DataProvider('calls')]
    public function the_owner_of_a_team_cannot_read_or_change_the_shipped_translations(string $method, string $url, array $body = []): void
    {
        $this->createAndActAs(role: 'owner');
        FakeAiDriver::swap('{}');

        $this->json($method, $url, $body)->assertForbidden();

        $this->assertSame('Paramètres de confidentialité', app(Translations::class)->texts('fr')['banner.title']);
    }

    #[Test]
    public function checking_a_text_stores_it_as_checked_against_the_current_source(): void
    {
        $this->createAndActAs(User::factory()->root()->create(), 'owner');
        $this->changeText('de', 'banner.rejectAll', 'Alles ablehnen');

        $this->putJson('/api/translations/fr', ['texts' => ['banner.rejectAll' => 'Tout refuser', 'banner.title' => 'Vos choix de confidentialité']])
            ->assertOk()
            ->assertJsonPath('entries.0.text', 'Vos choix de confidentialité')
            ->assertJsonPath('entries.0.state', 'checked')
            ->assertJsonPath('entries.3.state', 'checked')
            ->assertJsonPath('entries.3.stale', false);

        $this->assertSame(['drafts' => count(app(Translations::class)->paths()) - 2, 'checked' => 2, 'stale' => 0], array_intersect_key(
            $this->getJson('/api/translations')->json('9'),
            ['drafts' => 0, 'checked' => 0, 'stale' => 0],
        ));
        $this->assertSame(1, $this->getJson('/api/translations')->json('10.stale'));
    }

    #[Test]
    public function a_check_keeps_the_placeholders_and_known_paths(): void
    {
        $this->createAndActAs(User::factory()->root()->create(), 'owner');

        $this->putJson('/api/translations/fr', ['texts' => ['banner.placeholder' => 'Contenu bloqué.']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('texts.banner.placeholder');
        $this->putJson('/api/translations/fr', ['texts' => ['banner.nope' => 'Non']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('texts.banner.nope');
    }

    #[Test]
    public function an_installation_that_does_not_write_its_locale_files_refuses_changes(): void
    {
        config(['crumb.locales_editable' => false]);
        $this->createAndActAs(User::factory()->root()->create(), 'owner');

        $this->getJson('/api/translations/fr')->assertOk()->assertJsonPath('editable', false);
        $this->putJson('/api/translations/fr', ['texts' => ['banner.title' => 'Confidentialité']])->assertForbidden();
        $this->postJson('/api/translations/fr/draft')->assertForbidden();
    }

    #[Test]
    public function drafting_sends_only_stale_texts_and_stores_the_answer_as_ai_drafts(): void
    {
        $this->createAndActAs(User::factory()->root()->create(), 'owner');
        $this->changeText('de', 'banner.rejectAll', 'Alles ablehnen');
        $this->changeText('en', 'banner.placeholder', 'Content from {service} is blocked.');
        $driver = FakeAiDriver::swap(json_encode([
            'banner.rejectAll' => 'Refuser tout',
            // Lost its placeholder, so it is dropped and stays stale.
            'banner.placeholder' => 'Contenu bloqué.',
        ], JSON_THROW_ON_ERROR));

        $this->postJson('/api/translations/fr/draft')
            ->assertOk()
            ->assertJsonPath('drafted', 1)
            ->assertJsonPath('translation.entries.3.text', 'Refuser tout')
            ->assertJsonPath('translation.entries.3.state', 'ai-draft')
            ->assertJsonPath('translation.entries.3.stale', false)
            ->assertJsonPath('translation.entries.7.stale', true);

        $this->assertStringContainsString('French (France)', $driver->userPrompt());
        $this->assertStringContainsString('Alles ablehnen', $driver->userPrompt());
        $this->assertStringNotContainsString('Alles ablehnen', $driver->systemPrompt());
        $this->assertStringNotContainsString('banner.title', $driver->userPrompt());
        $this->assertTrue($driver->calls[0]['options']['json']);
    }

    #[Test]
    public function drafting_needs_something_stale_and_a_configured_provider(): void
    {
        $this->createAndActAs(User::factory()->root()->create(), 'owner');
        FakeAiDriver::swap('{}');

        $this->postJson('/api/translations/fr/draft')->assertUnprocessable()->assertJsonValidationErrors('locale');

        $this->changeText('de', 'banner.close', 'Zumachen');
        FakeAiDriver::swap('{}')->unconfigured();
        $this->postJson('/api/translations/fr/draft')->assertServiceUnavailable()->assertJsonPath('reason', 'not_configured');
    }

    #[Test]
    public function the_action_knows_every_translated_language_and_refuses_people_without_the_ability(): void
    {
        $this->assertSame(
            array_values(array_diff(Translations::LOCALES, Translations::SOURCES)),
            array_keys(DraftTranslation::LANGUAGES),
        );

        $this->createAndActAs(role: 'owner');
        FakeAiDriver::swap('{}');

        $this->postJson('/api/ai/stream', ['action' => 'translations.draft', 'args' => ['locale' => 'fr', 'paths' => ['banner.title']]])
            ->assertForbidden();
    }
}
