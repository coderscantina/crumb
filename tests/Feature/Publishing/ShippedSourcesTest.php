<?php

declare(strict_types=1);

namespace Tests\Feature\Publishing;

use App\Actions\Publishing\Compiled;
use App\Actions\Publishing\CompileProject;
use App\Actions\Scanning\FindingMatcher;
use App\Enums\ClientRights;
use App\Models\Service;
use App\Support\LocaleSources;
use App\Support\ServiceCatalog;
use App\Support\Translations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

/**
 * The shipped locale sources and the service catalogue are data the
 * published files are made from, so they are checked like the files.
 */
#[CoversClass(LocaleSources::class)]
#[CoversClass(ServiceCatalog::class)]
final class ShippedSourcesTest extends TestCase
{
    use PublishesProjects;
    use RefreshDatabase;

    #[Test]
    public function every_locale_source_has_the_same_texts_and_describes_every_catalogue_service(): void
    {
        $sources = app(LocaleSources::class)->all();
        $catalog = array_keys(app(ServiceCatalog::class)->all());
        $shape = fn (array $source): array => [
            array_keys($source['banner']),
            array_keys($source['categories']),
            array_keys($source['services']),
        ];

        $this->assertSame(Translations::LOCALES, array_keys($sources));
        $this->assertSame(LocaleSources::BANNER_KEYS, array_keys($sources['en']['banner']));

        foreach ($sources as $locale => $source) {
            $this->assertSame($shape($sources['en']), $shape($source), "{$locale}.json has other keys than en.json");
            $this->assertEqualsCanonicalizing($catalog, array_keys($source['services']), "{$locale}.json describes other services than the catalogue");
            $this->assertStringContainsString('{privacyPolicy}', $source['banner']['description']);
            $this->assertStringContainsString('{service}', $source['banner']['placeholder']);
        }
    }

    /**
     * The runtime and the finding matcher take the first service whose host
     * matches, so a host two catalogue services share would go to whichever
     * comes first in a project.
     */
    #[Test]
    public function no_two_catalogue_services_claim_the_same_host(): void
    {
        $hosts = [];
        foreach (app(ServiceCatalog::class)->all() as $entry) {
            foreach ($entry['hosts'] as $host) {
                $hosts[] = [$entry['key'], $host];
            }
        }

        foreach ($hosts as $i => [$key, $host]) {
            foreach (array_slice($hosts, $i + 1) as [$otherKey, $other]) {
                $overlap = FindingMatcher::matchesHost($host, ltrim($other, '*.')) || FindingMatcher::matchesHost($other, ltrim($host, '*.'));
                $this->assertFalse($key !== $otherKey && $overlap, "{$key} ({$host}) and {$otherKey} ({$other}) claim the same host");
            }
        }
    }

    #[Test]
    public function a_project_with_every_catalogue_service_compiles_to_valid_files(): void
    {
        $this->fakePublishing();
        $this->createAndActAs(role: 'admin');
        $project = $this->projectFor(ClientRights::ReadOnly);

        foreach (app(ServiceCatalog::class)->all() as $entry) {
            Service::factory()->in($entry['category'])->create([
                'project_id' => $project->id,
                'key' => $entry['key'],
                'catalog_key' => $entry['key'],
                'name' => $entry['name'],
                // An entry for the site's own cookies names neither; the admin fills in the project's.
                'vendor' => $entry['vendor'] ?: $project->client->name,
                'privacy_policy_url' => $entry['privacyPolicyUrl'] ?: 'https://example.com/privacy',
                'hosts' => $entry['hosts'],
                'cookies' => $entry['cookies'],
                'storage' => $entry['storage'],
                'consent_mode' => $entry['consentMode'],
            ]);
        }

        $compiled = app(CompileProject::class)->execute($project->fresh() ?? $project);
        $config = Compiled::stamp($compiled->config, 1, 1, self::PUBLISH_URL.'/l/x.v1/');

        $this->assertSame([], $this->schemaErrors('Config', Compiled::json($config)));
        foreach ((array) $compiled->locales as $locale => $file) {
            $this->assertSame([], $this->schemaErrors('LocaleFile', Compiled::json($file)), (string) $locale);
        }
    }
}
