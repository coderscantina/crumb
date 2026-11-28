<?php

declare(strict_types=1);

namespace Tests\Feature\Hosted;

use App\Actions\Consent\RecordConsent;
use App\Actions\Hosted\AcceptDpa;
use App\Enums\ClientRights;
use App\Models\Client;
use App\Models\ConsentRecord;
use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use App\Mutations\Project\CreateProject;
use App\Support\Hosted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\RecordsConsent;
use Tests\TestCase;

/**
 * Hosted fair use (decision 0013), from config: projects per team and
 * retained consent records per team. Self-hosters have neither limit.
 */
#[CoversClass(Hosted::class)]
#[CoversClass(CreateProject::class)]
#[CoversClass(RecordConsent::class)]
final class FairUseTest extends TestCase
{
    use InteractsWithReactive;
    use RecordsConsent;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['crumb.hosted.enabled' => true, 'crumb.hosted.limits.projects' => 3, 'crumb.hosted.limits.records' => 2]);
    }

    #[Test]
    public function the_defaults_are_twenty_five_projects_and_a_million_records(): void
    {
        $this->refreshApplication();

        $this->assertSame(25, config('crumb.hosted.limits.projects'));
        $this->assertSame(1_000_000, config('crumb.hosted.limits.records'));
    }

    #[Test]
    public function a_team_at_its_project_limit_cannot_add_one_and_another_team_still_can(): void
    {
        $owner = $this->createAndActAs(role: 'owner');
        app(AcceptDpa::class)->execute($this->team()->id, $owner);
        $client = Client::factory()->rights(ClientRights::Edit)->create(['team_id' => $this->team()->id]);
        Project::factory()->count(3)->create(['team_id' => $this->team()->id, 'client_id' => $client->id]);
        $args = ['clientId' => $client->id, 'name' => 'Shop', 'domains' => ['shop.example.com'], 'defaultLocale' => 'de'];

        $this->mutate('projects.create', $args)->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->assertSame(3, Project::query()->withoutTeamScope()->count());

        $team = Team::factory()->create();
        $other = User::factory()->create();
        $this->assignRole($other, 'owner', $team);
        $this->actingAs($other);
        app(AcceptDpa::class)->execute($team->id, $other);
        $theirs = Client::factory()->create(['team_id' => $team->id]);
        $this->mutate('projects.create', [...$args, 'clientId' => $theirs->id])->assertOk();

        config(['crumb.hosted.enabled' => false]);
        $this->mutate('projects.create', [...$args, 'clientId' => $theirs->id])->assertOk();
    }

    #[Test]
    public function a_team_at_its_record_limit_records_nothing_more_while_another_team_does(): void
    {
        $project = $this->publishedProject();
        $this->sendBeacon($this->beaconFor($project))->assertNoContent();
        $this->sendBeacon($this->beaconFor($project))->assertNoContent();
        Cache::flush();

        $this->sendBeacon($this->beaconFor($project))->assertStatus(429);

        $other = $this->publishedProject();
        $this->sendBeacon($this->beaconFor($other))->assertNoContent();
        $this->assertSame(1, ConsentRecord::query()->withoutTeamScope()->where('team_id', $other->team_id)->count());
        $this->assertSame(2, ConsentRecord::query()->withoutTeamScope()->where('team_id', $project->team_id)->count());

        config(['crumb.hosted.enabled' => false]);
        $this->sendBeacon($this->beaconFor($project))->assertNoContent();
    }
}
