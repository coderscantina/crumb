<?php

declare(strict_types=1);

namespace Tests\Feature\Project;

use App\Actions\Projects\PromoteEnvironment;
use App\Enums\ClientRights;
use App\Models\Project;
use App\Models\Publication;
use App\Models\Service;
use App\Queries\Project\PromoteReviewProject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(PromoteReviewProject::class)]
#[CoversClass(PromoteEnvironment::class)]
final class PromoteReviewProjectTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakePublishing();
        $this->createAndActAs(role: 'admin');
    }

    #[Test]
    public function the_review_shows_what_production_gets_and_what_it_published_meanwhile(): void
    {
        $production = $this->projectFor(ClientRights::Edit);
        $production->update(['cookie_domain' => 'example.com']);
        $this->mutate('projects.publish', ['id' => $production->id])->assertOk();
        $this->travel(1)->minutes();
        $environment = Project::query()->findOrFail(
            $this->mutate('projects.createEnvironment', ['projectId' => $production->id, 'name' => 'relaunch', 'copy' => true])->json('result.id'),
        );
        $this->travel(1)->minutes();
        Service::factory()->create(['project_id' => $production->id, 'key' => 'hotfix']);
        $this->mutate('projects.publish', ['id' => $production->id])->assertOk();
        Service::factory()->create(['project_id' => $environment->id, 'key' => 'hotjar']);

        $review = $this->postJson('/rq/subscribe', ['query' => 'projects.promoteReview', 'args' => ['projectId' => $environment->id]])
            ->assertOk()
            ->assertJsonPath('result.productionId', $production->id)
            ->assertJsonPath('result.asksAgain', true)
            ->assertJsonPath('result.problems', [])
            ->assertJsonCount(1, 'result.productionPublishes')
            ->assertJsonPath('result.productionPublishes.0.configVersion', 2)
            ->json('result');

        $this->assertSame([['service-added', 'hotjar'], ['service-removed', 'hotfix']], array_map(fn (array $change): array => [$change['type'], $change['key']], $review['changes']));
        $this->assertSame([['service-added', 'hotfix']], array_map(fn (array $change): array => [$change['type'], $change['key']], $review['productionChanges']));

        // The review compiled exactly what the promote publishes.
        $this->mutate('projects.promote', ['id' => $environment->id])->assertOk()->assertJsonPath('result.configVersion', 3);
        $preview = $this->postJson('/rq/subscribe', ['query' => 'projects.promoteReview', 'args' => ['projectId' => $environment->id]])
            ->assertOk()
            ->assertJsonPath('result.unchanged', true)
            ->assertJsonPath('result.productionPublishes', [])
            ->json('result');
        $this->assertSame([], $preview['changes']);
        $this->assertSame(3, Publication::query()->where('project_id', $production->id)->count());
    }

    #[Test]
    public function production_has_no_promote_review(): void
    {
        $production = $this->projectFor(ClientRights::Edit);

        $this->postJson('/rq/subscribe', ['query' => 'projects.promoteReview', 'args' => ['projectId' => $production->id]])->assertForbidden();
    }
}
