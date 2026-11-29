<?php

declare(strict_types=1);

namespace Tests\Feature\Tcf;

use App\Actions\Publishing\Publish;
use App\Actions\Tcf\SuspendTcf;
use App\Console\Commands\TcfSuspendCommand;
use App\Enums\ClientRights;
use App\Enums\PublicationStatus;
use App\Enums\SystemPublication;
use App\Models\Project;
use App\Models\Publication;
use App\Models\Service;
use App\Models\TcfSuspension;
use App\Models\Team;
use App\Models\User;
use App\Support\CurrentTeam;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\Concerns\SyncsVendorList;
use Tests\TestCase;

/** The operator's switch for a publisher who misuses the CMP (G3). */
#[CoversClass(SuspendTcf::class)]
#[CoversClass(TcfSuspendCommand::class)]
final class TcfSuspensionTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;
    use SyncsVendorList;

    private Filesystem $disk;

    private User $root;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->disk = $this->fakePublishing();
        $this->root = $this->createAndActAs(role: 'admin');
        $this->root->is_root = true;
        $this->root->save();
        $this->syncVendorList();
        $this->project = $this->tcfProject(ClientRights::Approve);
    }

    /** A published TCF project with the ads service on Google, governed by TCF. */
    private function tcfProject(ClientRights $rights, ?Team $team = null): Project
    {
        $project = $this->projectFor($rights, $team);

        return app(CurrentTeam::class)->run($project->team_id, function () use ($project): Project {
            $project->update(['privacy_policy_url' => 'https://example.com/privacy', 'theme' => self::TCF_THEME]);
            Service::factory()->in('marketing')->create(['project_id' => $project->id, 'key' => 'ads', 'tcf_vendor' => 755, 'load' => 'tcf']);
            $project->tcfSetting()->forceCreate(['team_id' => $project->team_id, 'enabled' => true, 'vendors' => [8, 755], 'publisher_country_code' => 'AT']);
            $this->publish($project);

            return $project;
        });
    }

    private function publish(Project $project): Publication
    {
        $publish = app(Publish::class);
        $publication = $publish->request($project->refresh(), $this->root);

        return $publication->status === PublicationStatus::Pending ? $publish->approve($publication, $this->root) : $publication;
    }

    /** @return array<string, mixed> */
    private function live(Project $project): array
    {
        return json_decode($this->configIn((string) $this->disk->get("p_{$project->key}.js")), true);
    }

    #[Test]
    public function root_suspends_a_project_and_tcf_goes_off_at_once_without_approval(): void
    {
        $this->project->update(['imprint_url' => 'https://example.com/imprint']);
        $request = app(Publish::class)->request($this->project->refresh(), $this->root);
        $this->assertSame(PublicationStatus::Pending, $request->status, 'the client approves');

        $this->mutate('tcfSuspensions.create', ['projectId' => $this->project->id, 'teamId' => null, 'reason' => 'Ads load before any choice (IAB ticket 123).'])
            ->assertOk()
            ->assertJsonPath('result.reason', 'Ads load before any choice (IAB ticket 123).')
            ->assertJsonPath('result.suspendedBy', $this->root->name);

        // The ads service waits for its category again, a change of its load mode: visitors are asked again.
        $live = $this->project->livePublication()->firstOrFail();
        $this->assertSame([2, 2, SystemPublication::TcfSuspended, $this->root->id], [$live->config_version, $live->scope_version, $live->system, $live->requested_by]);
        $config = $this->live($this->project);
        $this->assertNull($config['tcf']);
        $this->assertSame([['key' => 'ads', 'tcfVendor' => null]], array_map(fn (array $service): array => array_intersect_key($service, ['key' => 0, 'tcfVendor' => 0, 'load' => 0]), $config['services']));
        $this->assertSame([], $this->schemaErrors('Config', $this->configIn((string) $this->disk->get("p_{$this->project->key}.v2.js"))));
        $this->assertArrayNotHasKey('tcf', json_decode((string) $this->disk->get("l/{$this->project->key}.v2/en.json"), true));
        $this->assertArrayNotHasKey('imprint', json_decode((string) $this->disk->get("l/{$this->project->key}.v2/en.json"), true)['links'], 'other edits stay unpublished');
        $this->assertSame(PublicationStatus::Superseded, $request->refresh()->status, 'approving it would bring TCF back');

        $this->postJson('/rq/subscribe', ['query' => 'tcfSettings.show', 'args' => ['projectId' => $this->project->id]])
            ->assertOk()->assertJsonPath('result.suspendedAt', TcfSuspension::query()->sole()->created_at?->toIso8601String());
        $this->assertNull(json_decode($this->configIn((string) $this->disk->get('p_'.$this->project->key.'.v'.$this->publish($this->project)->config_version.'.js')), true)['tcf'], 'a publish keeps it off');

        $this->mutate('tcfSuspensions.lift', ['id' => TcfSuspension::query()->sole()->id])->assertOk()->assertJsonPath('result.liftedAt', now()->toIso8601String());
        $this->assertNull($this->live($this->project)['tcf'], 'lifting publishes nothing');
    }

    #[Test]
    public function the_command_suspends_a_whole_team_and_lifts_it(): void
    {
        $other = $this->tcfProject(ClientRights::Edit, Team::factory()->create());
        $second = $this->tcfProject(ClientRights::Edit);

        $this->artisan('tcf:suspend', ['--team' => $this->project->team_id])->expectsOutputToContain('Give the reason')->assertExitCode(2);
        $this->artisan('tcf:suspend', ['--team' => $this->project->team_id, '--reason' => 'Misuse reported by IAB.'])
            ->expectsOutputToContain('TCF went off on 2 live projects')
            ->assertSuccessful();

        $this->assertNull($this->live($this->project)['tcf']);
        $this->assertNull($this->live($second)['tcf']);
        $this->assertSame([8, 755], $this->live($other)['tcf']['vendors'], 'another team keeps TCF');
        $suspension = TcfSuspension::query()->sole();
        $this->assertSame([null, null, 'Misuse reported by IAB.'], [$suspension->project_id, $suspension->suspended_by, $suspension->reason]);

        $this->artisan('tcf:suspend')->expectsTable(['Team', 'Project', 'Since', 'Reason'], [[$this->project->team_id, 'every project', $suspension->created_at?->toDateTimeString(), 'Misuse reported by IAB.']])->assertSuccessful();

        $this->artisan('tcf:suspend', ['--team' => $this->project->team_id, '--lift' => true])->expectsOutputToContain('Lifted')->assertSuccessful();
        $this->assertNotNull($suspension->refresh()->lifted_at);
        $this->assertSame([8, 755], json_decode($this->configIn((string) $this->disk->get('p_'.$this->project->key.'.v'.$this->publish($this->project)->config_version.'.js')), true)['tcf']['vendors']);
    }

    #[Test]
    public function only_root_suspends_lifts_or_lists(): void
    {
        $this->root->is_root = false;
        $this->root->save();
        $suspension = TcfSuspension::query()->create(['team_id' => $this->project->team_id, 'reason' => 'x']);

        $this->mutate('tcfSuspensions.create', ['projectId' => $this->project->id, 'teamId' => null, 'reason' => 'x'])->assertForbidden();
        $this->mutate('tcfSuspensions.lift', ['id' => $suspension->id])->assertForbidden();
        $this->postJson('/rq/subscribe', ['query' => 'tcfSuspensions.list'])->assertForbidden();
        $this->assertNotNull($this->live($this->project)['tcf']);
        $this->assertNull($suspension->refresh()->lifted_at);
    }

    #[Test]
    public function a_suspension_names_a_project_or_a_team(): void
    {
        $this->mutate('tcfSuspensions.create', ['projectId' => null, 'teamId' => null, 'reason' => 'x'])->assertUnprocessable()->assertJsonValidationErrors(['projectId', 'teamId']);
        $this->mutate('tcfSuspensions.create', ['projectId' => $this->project->id, 'teamId' => $this->project->team_id, 'reason' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('projectId');
        $this->assertSame(0, TcfSuspension::query()->count());
    }
}
