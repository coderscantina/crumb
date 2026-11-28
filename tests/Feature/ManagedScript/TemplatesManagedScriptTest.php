<?php

declare(strict_types=1);

namespace Tests\Feature\ManagedScript;

use App\Queries\ManagedScript\TemplatesManagedScript;
use App\Support\ScriptTemplates;
use App\Support\ServiceCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

/**
 * The shipped script templates (resources/catalog/scripts). A parameter's
 * pattern is all that keeps a value out of the code a visitor's browser
 * runs, so every template is checked here.
 */
#[CoversClass(TemplatesManagedScript::class)]
#[CoversClass(ScriptTemplates::class)]
final class TemplatesManagedScriptTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;

    /** Values no parameter may accept: each would end a string, a tag or a URL. */
    private const array HOSTILE = ["a'b", 'a"b', 'a`b', 'a\\b', 'a<b', 'a>b', 'a b', "a\nb", "\n", 'a;b', 'a(b', 'a{b', ''];

    #[Test]
    public function the_query_lists_every_template_with_its_service_category_and_source(): void
    {
        $this->createAndActAs(role: 'member');

        $templates = $this->postJson('/rq/subscribe', ['query' => 'managedScripts.templates'])->assertOk()->json('result');

        $this->assertGreaterThanOrEqual(33, count($templates));
        $ga4 = array_column($templates, null, 'key')['google-analytics'];
        $this->assertSame(['google-analytics', 'analytics', 'https://developers.google.com/tag-platform/security/guides/consent'], [$ga4['service'], $ga4['category'], $ga4['source']]);
        $this->assertEquals([['key' => 'measurementId', 'label' => 'Measurement ID', 'pattern' => '^G-[A-Z0-9]{4,16}$', 'example' => 'G-XXXXXXXXXX', 'default' => null]], $ga4['parameters']);
    }

    #[Test]
    public function every_template_belongs_to_a_catalogue_service_and_renders_valid_scripts_from_its_examples(): void
    {
        $templates = app(ScriptTemplates::class);
        $catalog = app(ServiceCatalog::class);

        foreach ($templates->all() as $key => $template) {
            $this->assertNotNull($catalog->find($template['service']), "{$key}: no catalogue service {$template['service']}");
            $this->assertStringStartsWith('https://', $template['source'], "{$key}: the vendor documentation it was taken from");
            $examples = array_column($template['parameters'], 'example', 'key');
            $this->assertSame([], $templates->invalid($template, $examples), "{$key}: its own examples fit");

            $scripts = $templates->render($template, $examples, $template['service']);
            $this->assertNotSame([], $scripts, $key);
            foreach ($scripts as $script) {
                $this->assertSame([], $this->schemaErrors('ManagedScript', (string) json_encode($script)), $key);
                $this->assertStringNotContainsString('{{', (string) json_encode($script), "{$key}: a placeholder no parameter fills");
            }

            // Every parameter is used: a value nobody reads is a field the agency fills for nothing.
            $source = (string) json_encode($template['scripts']);
            foreach (array_keys($examples) as $parameter) {
                $this->assertStringContainsString('{{'.$parameter.'}}', $source, "{$key}: {$parameter} is never used");
            }
        }
    }

    #[Test]
    public function no_parameter_of_any_template_accepts_a_value_that_could_leave_its_string(): void
    {
        $templates = app(ScriptTemplates::class);

        foreach ($templates->all() as $key => $template) {
            $examples = array_column($template['parameters'], 'example', 'key');

            foreach (array_keys($examples) as $parameter) {
                foreach (self::HOSTILE as $value) {
                    $this->assertContains($parameter, $templates->invalid($template, [...$examples, $parameter => $value]), "{$key}.{$parameter} accepts ".json_encode($value));
                    // After and before a valid value too: the pattern must be anchored at both ends.
                    if ($value !== '') {
                        $this->assertContains($parameter, $templates->invalid($template, [...$examples, $parameter => $examples[$parameter].$value]), "{$key}.{$parameter} accepts a suffix ".json_encode($value));
                        $this->assertContains($parameter, $templates->invalid($template, [...$examples, $parameter => $value.$examples[$parameter]]), "{$key}.{$parameter} accepts a prefix ".json_encode($value));
                    }
                }
            }
        }
    }
}
