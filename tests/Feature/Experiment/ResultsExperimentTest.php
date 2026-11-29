<?php

declare(strict_types=1);

namespace Tests\Feature\Experiment;

use App\Enums\ClientRights;
use App\Models\ConsentRecord;
use App\Models\Experiment;
use App\Models\Project;
use App\Queries\Experiment\ResultsExperiment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

/**
 * Decision 0024: an experiment's results count the first answers of the
 * versions that ran it, per variant, from the records.
 */
#[CoversClass(ResultsExperiment::class)]
final class ResultsExperimentTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakePublishing();
        $this->createAndActAs(role: 'member');
        $this->project = $this->projectFor(ClientRights::ReadOnly);
    }

    /** Publishes version 1 without and version 2 with a running experiment. */
    private function running(): Experiment
    {
        $this->mutate('projects.publish', ['id' => $this->project->id])->assertOk();
        $this->mutate('experiments.save', ['projectId' => $this->project->id, 'split' => 50, 'layout' => 'bar', 'position' => 'top', 'tokens' => [], 'texts' => []])->assertOk();
        $experiment = Experiment::query()->sole();
        $this->mutate('experiments.start', ['id' => $experiment->id])->assertOk();
        $this->mutate('projects.publish', ['id' => $this->project->id])->assertOk();

        return $experiment;
    }

    /**
     * @param  array<string, bool>  $choices
     */
    private function answers(int $count, ?string $variant, array $choices, int $version = 2): void
    {
        ConsentRecord::factory()->count($count)->choosing($choices)->create(['project_id' => $this->project->id, 'config_version' => $version, 'variant' => $variant]);
    }

    /** @return TestResponse<JsonResponse> */
    private function subscribe(?Project $project = null): TestResponse
    {
        return $this->postJson('/rq/subscribe', ['query' => 'experiments.results', 'args' => ['projectId' => ($project ?? $this->project)->id]]);
    }

    /** @return array<string, mixed> */
    private function results(): array
    {
        return $this->subscribe()->assertOk()->json('result.results');
    }

    #[Test]
    public function it_counts_the_first_answers_of_the_experiments_versions_per_variant(): void
    {
        $this->assertNull($this->subscribe($this->projectFor(ClientRights::ReadOnly))->assertOk()->json('result.results'));

        $this->running();
        $all = ['functional' => true, 'analytics' => true, 'marketing' => true];
        $none = ['functional' => false, 'analytics' => false, 'marketing' => false];
        $this->answers(3, 'a', $all);
        $this->answers(2, 'a', $none);
        $this->answers(1, 'b', ['functional' => true, 'analytics' => true, 'marketing' => false]);
        // Later changes, returning visitors and other versions do not count.
        $this->answers(4, null, $all);
        $this->answers(5, 'b', $all, version: 1);

        $results = $this->results();
        $this->assertSame('running', $results['status']);
        $this->assertEquals([
            ['variant' => 'a', 'answers' => 5, 'acceptedAll' => 3, 'rejectedAll' => 2, 'custom' => 0, 'answered' => ['functional' => 5, 'analytics' => 5, 'marketing' => 5], 'accepted' => ['functional' => 3, 'analytics' => 3, 'marketing' => 3]],
            ['variant' => 'b', 'answers' => 1, 'acceptedAll' => 0, 'rejectedAll' => 0, 'custom' => 1, 'answered' => ['functional' => 1, 'analytics' => 1, 'marketing' => 1], 'accepted' => ['functional' => 1, 'analytics' => 1, 'marketing' => 0]],
        ], $results['variants']);
        $this->assertSame(['functional', 'analytics', 'marketing'], array_column($results['categories'], 'key'));
        $this->assertNull($results['acceptAll'], 'not enough data yet');
    }

    #[Test]
    public function an_earlier_experiment_keeps_its_results_and_its_trail(): void
    {
        $first = $this->running();
        $this->answers(3, 'b', ['functional' => true, 'analytics' => true, 'marketing' => true]);
        $this->mutate('experiments.stop', ['id' => $first->id])->assertOk();
        $this->mutate('experiments.save', ['projectId' => $this->project->id, 'split' => 20, 'layout' => 'box', 'position' => 'bottom-left', 'tokens' => [], 'texts' => []])->assertOk();
        $second = Experiment::query()->whereKeyNot($first->id)->sole();
        $this->mutate('experiments.start', ['id' => $second->id])->assertOk();

        $latest = $this->subscribe()->assertOk()->json('result');
        $this->assertSame([$second->id, $first->id], array_column($latest['experiments'], 'id'));
        $this->assertSame($second->id, $latest['results']['id']);

        $earlier = $this->postJson('/rq/subscribe', ['query' => 'experiments.results', 'args' => ['projectId' => $this->project->id, 'experimentId' => $first->id]])
            ->assertOk()
            ->json('result');
        $this->assertSame([$first->id, 'stopped', 3], [$earlier['results']['id'], $earlier['results']['status'], $earlier['results']['variants'][1]['answers']]);

        $name = auth()->user()?->name;
        $this->assertSame([['started', $name], ['stopped', $name]], array_map(fn (array $step): array => [$step['step'], $step['actorName']], $earlier['experiments'][1]['trail']));
    }

    #[Test]
    public function a_difference_is_called_once_each_variant_has_a_hundred_answers(): void
    {
        $this->running();
        $all = ['functional' => true, 'analytics' => true, 'marketing' => true];
        $marketingOff = ['functional' => true, 'analytics' => true, 'marketing' => false];
        $this->answers(60, 'a', $all);
        $this->answers(39, 'a', $marketingOff);
        $this->answers(40, 'b', $all);
        $this->answers(59, 'b', $marketingOff);
        $this->assertNull($this->subscribe()->json('result.results.acceptAll'));
        $this->answers(1, 'b', $marketingOff);
        $this->answers(1, 'a', $marketingOff);
        $results = $this->results();
        // 60 of 100 against 40 of 100: z = 2.83.
        $this->assertTrue($results['acceptAll']);
        $this->assertSame([false, false, true], array_column($results['categories'], 'significant'));
    }
}
