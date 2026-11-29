<?php

declare(strict_types=1);

namespace Tests\Feature\Teams;

use App\Enums\ClientRights;
use App\Models\Client;
use App\Models\ConsentRecord;
use App\Models\InstallCheck;
use App\Models\Team;
use App\Queries\Team\OnboardingTeam;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(OnboardingTeam::class)]
final class OnboardingTeamTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;

    #[Test]
    public function it_follows_a_team_from_nothing_to_its_first_choice(): void
    {
        $this->fakePublishing();
        $this->createAndActAs(role: 'admin');

        $this->onboarding()->assertOk()->assertJsonPath('result', [
            'clients' => 0,
            'consented' => false,
            'installed' => false,
            'pointerUrl' => null,
            'projectId' => null,
            'projects' => 0,
            'published' => false,
        ]);

        $project = $this->projectFor(ClientRights::Edit);
        $this->onboarding()
            ->assertJsonPath('result.clients', 1)
            ->assertJsonPath('result.projects', 1)
            ->assertJsonPath('result.projectId', $project->id)
            ->assertJsonPath('result.pointerUrl', self::PUBLISH_URL."/p_{$project->key}.js")
            ->assertJsonPath('result.published', false);

        $this->mutate('projects.publish', ['id' => $project->id])->assertOk();
        $this->onboarding()->assertJsonPath('result.published', true)->assertJsonPath('result.installed', false);

        InstallCheck::query()->create(['project_id' => $project->id, 'checked_at' => now(), 'results' => [
            ['domain' => 'a.example', 'status' => InstallCheck::MISSING],
            ['domain' => 'b.example', 'status' => InstallCheck::FOUND],
        ]]);
        $this->onboarding()->assertJsonPath('result.installed', true)->assertJsonPath('result.consented', false);

        ConsentRecord::factory()->create(['project_id' => $project->id, 'created_at' => now()->subMinute()]);
        $this->artisan('consent:rollup --lag=0')->assertSuccessful();
        $this->onboarding()->assertJsonPath('result.consented', true);
    }

    #[Test]
    public function another_teams_progress_never_reaches_the_result(): void
    {
        $this->createAndActAs(role: 'admin');
        $other = Team::factory()->create();
        Client::factory()->create(['team_id' => $other->id]);
        $this->projectFor(ClientRights::Edit, $other);

        $this->onboarding()->assertOk()->assertJsonPath('result.clients', 0)->assertJsonPath('result.projects', 0);
    }

    #[Test]
    public function a_clients_person_is_refused(): void
    {
        $this->createAndActAs(role: 'admin');
        $this->actingAs($this->clientPerson(Client::factory()->create()));

        $this->onboarding()->assertForbidden();
    }

    /**
     * @return TestResponse<JsonResponse>
     */
    private function onboarding(): TestResponse
    {
        return $this->postJson('/rq/subscribe', ['query' => 'teams.onboarding']);
    }
}
