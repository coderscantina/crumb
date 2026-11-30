<?php

declare(strict_types=1);

namespace Tests\Feature\Experiment;

use App\Enums\ClientRights;
use App\Models\Experiment;
use App\Models\Project;
use App\Models\Team;
use App\Mutations\Experiment\ApplyExperiment;
use App\Mutations\Experiment\SaveExperiment;
use App\Mutations\Experiment\StartExperiment;
use App\Mutations\Experiment\StopExperiment;
use App\Queries\Experiment\ShowExperiment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Registry\Catalog;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(ShowExperiment::class)]
#[CoversClass(SaveExperiment::class)]
#[CoversClass(StartExperiment::class)]
#[CoversClass(StopExperiment::class)]
#[CoversClass(ApplyExperiment::class)]
final class ExperimentsTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createAndActAs(role: 'admin');
        $this->project = $this->projectFor(ClientRights::Edit);
        $this->project->update([
            'theme' => [...$this->project->theme, 'settingsButton' => 'bottom-left'],
            'texts' => ['en' => ['banner.title' => 'Cookies', 'banner.save' => 'Keep']],
        ]);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function args(array $changes = []): array
    {
        return [
            'projectId' => $this->project->id,
            'split' => 50,
            'layout' => 'bar',
            'position' => 'bottom',
            'tokens' => ['primary' => '#0f6b5c'],
            'texts' => ['en' => ['banner.description' => 'We would like to measure visits.', 'banner.rejectAll' => '  ']],
            ...$changes,
        ];
    }

    private function experiment(): Experiment
    {
        return Experiment::query()->where('project_id', $this->project->id)->sole();
    }

    #[Test]
    public function a_draft_is_saved_and_changed_until_it_starts(): void
    {
        $this->mutate('experiments.save', $this->args())
            ->assertOk()
            ->assertJsonPath('result.status', 'draft')
            ->assertJsonPath('result.tokens.primary', '#0f6b5c')
            ->assertJsonPath('result.texts', ['en' => ['banner.description' => 'We would like to measure visits.']]);

        $this->mutate('experiments.save', $this->args(['split' => 30]))->assertOk()->assertJsonPath('result.split', 30);
        $this->postJson('/rq/subscribe', ['query' => 'experiments.show', 'args' => ['projectId' => $this->project->id]])
            ->assertOk()
            ->assertJsonPath('result.experiment.split', 30);

        $id = $this->experiment()->id;
        $this->mutate('experiments.start', ['id' => $id])->assertOk()->assertJsonPath('result.status', 'running');
        $this->mutate('experiments.start', ['id' => $id])->assertUnprocessable();
        $this->mutate('experiments.save', $this->args(['split' => 70]))->assertUnprocessable()->assertJsonValidationErrors('experiment');
        $this->assertSame(30, $this->experiment()->split);
    }

    #[Test]
    public function variant_b_passes_the_same_guardrails_as_the_main_banner(): void
    {
        $this->mutate('experiments.save', $this->args(['tokens' => ['background' => '#ffffff', 'text' => '#dddddd']]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('tokens.text');
        $this->mutate('experiments.save', $this->args(['layout' => 'bar', 'position' => 'top-left']))->assertUnprocessable()->assertJsonValidationErrors('position');
        $this->mutate('experiments.save', $this->args(['split' => 95]))->assertUnprocessable()->assertJsonValidationErrors('split');
        $this->mutate('experiments.save', $this->args(['texts' => ['en' => ['banner.placeholder' => 'Load']]]))->assertUnprocessable();
        $this->mutate('experiments.save', $this->args(['texts' => ['fr' => ['banner.title' => 'Cookies']]]))->assertUnprocessable();
        $this->assertSame(0, Experiment::query()->count());

        // The project's custom CSS applies to variant b too, so it is checked again on start.
        $this->mutate('experiments.save', $this->args(['tokens' => []]))->assertOk();
        $this->project->update(['theme' => [...$this->project->theme, 'css' => '.layer { animation: none; }']]);
        $this->mutate('experiments.start', ['id' => $this->experiment()->id])->assertUnprocessable()->assertJsonValidationErrors('css');
    }

    #[Test]
    public function stopping_ends_it_and_applying_makes_variant_b_the_main_banner(): void
    {
        $this->mutate('experiments.save', $this->args())->assertOk();
        $id = $this->experiment()->id;
        $this->mutate('experiments.apply', ['id' => $id])->assertUnprocessable();
        $this->mutate('experiments.start', ['id' => $id])->assertOk();
        $this->mutate('experiments.stop', ['id' => $id])->assertOk()->assertJsonPath('result.status', 'stopped');
        $this->mutate('experiments.stop', ['id' => $id])->assertUnprocessable();

        $this->mutate('experiments.apply', ['id' => $id])->assertOk()->assertJsonPath('result.status', 'applied')
            ->assertJsonPath('result.trail.*.step', ['started', 'stopped', 'applied']);
        $this->mutate('experiments.apply', ['id' => $id])->assertUnprocessable();

        $project = $this->project->fresh();
        // Applying keeps the project's settings button, which variant b never edits. assertEquals:
        // MySQL's JSON columns don't keep key order, for the theme and the texts.
        $this->assertEquals(['layout' => 'bar', 'position' => 'bottom', 'tokens' => ['primary' => '#0f6b5c'], 'css' => '', 'settingsButton' => 'bottom-left'], $project?->theme);
        $this->assertEquals(['en' => ['banner.title' => 'Cookies', 'banner.save' => 'Keep', 'banner.description' => 'We would like to measure visits.']], $project->texts);

        // The next one starts as a new draft; the applied one keeps its results.
        $this->mutate('experiments.save', $this->args())->assertOk()->assertJsonPath('result.status', 'draft');
        $this->assertSame(2, Experiment::query()->count());
    }

    #[Test]
    public function a_client_person_without_the_edit_right_sees_it_but_changes_nothing(): void
    {
        $this->mutate('experiments.save', $this->args())->assertOk();
        $readOnly = $this->projectFor(ClientRights::ReadOnly);
        $this->actingAs($this->clientPerson($readOnly->client));

        $this->mutate('experiments.save', $this->args(['projectId' => $readOnly->id]))->assertForbidden();
        $this->postJson('/rq/subscribe', ['query' => 'experiments.show', 'args' => ['projectId' => $readOnly->id]])
            ->assertOk()
            ->assertJsonPath('result.experiment', null);
        $this->postJson('/rq/subscribe', ['query' => 'experiments.show', 'args' => ['projectId' => $this->project->id]])->assertForbidden();
        $this->mutate('experiments.start', ['id' => $this->experiment()->id])->assertForbidden();
    }

    #[Test]
    public function an_admin_of_another_team_reaches_nothing_and_changes_nothing(): void
    {
        $theirs = $this->projectFor(ClientRights::Edit, Team::factory()->create());
        $experiment = new Experiment(['project_id' => $theirs->id, 'split' => 50, 'theme' => ['layout' => 'box', 'position' => 'center', 'tokens' => []], 'texts' => []]);
        $experiment->team_id = $theirs->team_id;
        $experiment->save();

        $operations = [
            'experiments.show' => ['projectId' => $theirs->id],
            'experiments.results' => ['projectId' => $theirs->id],
            'experiments.save' => $this->args(['projectId' => $theirs->id]),
            'experiments.start' => ['id' => $experiment->id],
            'experiments.stop' => ['id' => $experiment->id],
            'experiments.apply' => ['id' => $experiment->id],
        ];
        $catalog = app(Catalog::class);
        $ours = array_filter([...array_keys($catalog->queries()), ...array_keys($catalog->mutations())], fn (string $name): bool => str_starts_with($name, 'experiments.'));
        $this->assertEqualsCanonicalizing(array_values($ours), array_keys($operations), 'every operation has a cross-team case');

        foreach (['experiments.show', 'experiments.results'] as $query) {
            $this->postJson('/rq/subscribe', ['query' => $query, 'args' => $operations[$query]])->assertNotFound();
        }
        foreach (array_slice($operations, 2) as $name => $args) {
            $this->mutate($name, $args)->assertNotFound();
        }

        $this->assertNull(Experiment::query()->withoutTeamScope()->findOrFail($experiment->id)->started_at);
        $this->assertSame(1, Experiment::query()->withoutTeamScope()->count());
    }
}
