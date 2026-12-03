<?php

declare(strict_types=1);

namespace Tests\Feature\Publishing;

use App\Actions\Publishing\CompileProject;
use App\Actions\Publishing\WritePublication;
use App\Enums\ClientRights;
use App\Models\Experiment;
use App\Models\Project;
use App\Models\Publication;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

/**
 * Decision 0024: a running experiment publishes variant b beside the main
 * banner, from the version it first ran in, and never changes the consent
 * scope.
 */
#[CoversClass(CompileProject::class)]
#[CoversClass(WritePublication::class)]
final class ExperimentPublishTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;

    private Filesystem $disk;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->disk = $this->fakePublishing();
        $this->createAndActAs(role: 'admin');
        $this->project = $this->projectFor(ClientRights::ReadOnly);
        $this->project->update([
            'theme' => ['layout' => 'box', 'position' => 'bottom-right', 'tokens' => [], 'css' => '.title { letter-spacing: 0; }', 'settingsButton' => 'bottom-left'],
            'texts' => ['de' => ['banner.title' => 'Datenschutz']],
        ]);
    }

    /** @return array<string, mixed> */
    private function config(int $version): array
    {
        return json_decode($this->configIn((string) $this->disk->get("p_{$this->project->key}.v{$version}.js")), true);
    }

    private function publish(): Publication
    {
        $this->mutate('projects.publish', ['id' => $this->project->id])->assertOk();

        return Publication::query()->where('project_id', $this->project->id)->orderByDesc('config_version')->firstOrFail();
    }

    #[Test]
    public function a_running_experiment_publishes_variant_b_from_its_first_version_on_without_asking_again(): void
    {
        $this->publish();
        $this->mutate('experiments.save', [
            'projectId' => $this->project->id,
            'split' => 30,
            'layout' => 'bar',
            'position' => 'top',
            'tokens' => ['radius' => '0'],
            'texts' => ['de' => ['banner.description' => 'Wir würden gern Besuche zählen.']],
        ])->assertOk();
        $experiment = Experiment::query()->sole();

        $this->assertNull($this->publish()->experiment_id, 'a draft is not published');
        $this->mutate('experiments.start', ['id' => $experiment->id])->assertOk();
        $second = $this->publish();
        $third = $this->publish();

        $this->assertSame([$experiment->id, $experiment->id], [$second->experiment_id, $third->experiment_id]);
        $this->assertSame([1, 1, 1], [$second->scope_version, $third->scope_version, $this->config(4)['scopeVersion']]);
        // assertEquals: MySQL's JSON columns don't keep key order.
        $this->assertEquals([
            'id' => $experiment->id,
            'since' => 3,
            'split' => 30,
            // Variant b keeps the main banner's custom CSS and its way back to the settings.
            'theme' => ['layout' => 'bar', 'position' => 'top', 'tokens' => ['radius' => '0'], 'css' => '.title { letter-spacing: 0; }', 'settingsButton' => 'bottom-left'],
        ], $this->config(4)['experiment']);
        $this->assertSame([], $this->schemaErrors('Config', $this->configIn((string) $this->disk->get("p_{$this->project->key}.v4.js"))));
        // The experiment code runs before the loader, only while the experiment runs.
        $runtime = base_path('tests/Fixtures/runtime/');
        $withExperiment = ";\n".file_get_contents("{$runtime}experiment.js")."\n".file_get_contents("{$runtime}loader-opt-in.js");
        $this->assertStringEndsWith($withExperiment, (string) $this->disk->get("p_{$this->project->key}.v4.js"));

        $main = json_decode((string) $this->disk->get("l/{$this->project->key}.v4/de.json"), true);
        $variant = json_decode((string) $this->disk->get("l/{$this->project->key}.v4/b/de.json"), true);
        $this->assertSame([], $this->schemaErrors('LocaleFile', (string) $this->disk->get("l/{$this->project->key}.v4/b/de.json")));
        $this->assertSame(['Datenschutz', 'Datenschutz'], [$main['banner']['title'], $variant['banner']['title']]);
        $this->assertSame('Wir würden gern Besuche zählen.', $variant['banner']['description']);
        $this->assertNotSame($variant['banner']['description'], $main['banner']['description']);
        // Without overrides in a locale, variant b's file is the main one.
        $this->assertSame($this->disk->get("l/{$this->project->key}.v4/en.json"), $this->disk->get("l/{$this->project->key}.v4/b/en.json"));

        $this->mutate('experiments.stop', ['id' => $experiment->id])->assertOk();
        $stopped = $this->publish();
        $this->assertNull($stopped->experiment_id);
        $this->assertSame(1, $stopped->scope_version);
        $this->assertArrayNotHasKey('experiment', $this->config(5));
        $this->assertFalse($this->disk->exists("l/{$this->project->key}.v5/b/de.json"));
        $this->assertStringNotContainsString((string) file_get_contents("{$runtime}experiment.js"), (string) $this->disk->get("p_{$this->project->key}.v5.js"));
    }
}
