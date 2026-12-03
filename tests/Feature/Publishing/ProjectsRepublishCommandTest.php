<?php

declare(strict_types=1);

namespace Tests\Feature\Publishing;

use App\Actions\Publishing\Publish;
use App\Actions\Publishing\RepublishProjects;
use App\Actions\Publishing\WritePublication;
use App\Console\Commands\ProjectsRepublishCommand;
use App\Enums\ClientRights;
use App\Enums\PublicationStatus;
use App\Enums\SystemPublication;
use App\Models\Project;
use App\Models\Service;
use App\Models\User;
use App\Support\CurrentTeam;
use App\Support\RuntimeBuild;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\Concerns\SyncsVendorList;
use Tests\TestCase;

#[CoversClass(ProjectsRepublishCommand::class)]
#[CoversClass(RepublishProjects::class)]
final class ProjectsRepublishCommandTest extends TestCase
{
    use PublishesProjects;
    use RefreshDatabase;
    use SyncsVendorList;

    private Project $project;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakePublishing();
        $this->admin = $this->createAndActAs(role: 'admin');
        $this->project = $this->projectFor(ClientRights::Approve);
        $this->publish($this->project);
    }

    #[Test]
    public function it_publishes_what_is_live_again_with_the_installed_runtime_once(): void
    {
        // Edits that are not published, and a request the client has not decided on.
        $this->inTeam(function (): void {
            Service::factory()->in('marketing')->create(['project_id' => $this->project->id, 'key' => 'ads']);
            app(Publish::class)->request($this->project->refresh(), $this->admin);
        });
        $before = $this->project->livePublication()->firstOrFail();
        $this->installRuntime();

        $this->artisan('projects:republish', ['--dry-run' => true])
            ->expectsOutputToContain("Would republish 1 project: {$this->project->key}.")
            ->assertSuccessful();
        $this->assertSame(1, $this->project->livePublication()->value('config_version'));

        $this->artisan('projects:republish')->expectsOutputToContain("Republished 1 project: {$this->project->key}.")->assertSuccessful();

        $live = $this->project->livePublication()->firstOrFail();
        $this->assertSame([PublicationStatus::Published, 2, 1, SystemPublication::RuntimeUpdate], [$live->status, $live->config_version, $live->scope_version, $live->system]);
        $this->assertSame('/* the new runtime */', WritePublication::runtimeOf($this->project, 2));
        $this->assertEquals($before->config->services, $live->config->services);
        $this->assertEquals($before->locales, $live->locales);
        $this->assertNotNull($this->project->pendingPublication()->first(), 'the request still waits');

        $this->artisan('projects:republish')->expectsOutputToContain("Already on the installed runtime: 1 project: {$this->project->key}.")->assertSuccessful();
        $this->assertSame(2, $this->project->livePublication()->value('config_version'));
    }

    #[Test]
    public function it_takes_only_the_named_projects_and_names_the_unknown_ones(): void
    {
        $other = $this->projectFor(ClientRights::ReadOnly);
        $this->publish($other);
        $this->installRuntime();

        $this->artisan('projects:republish', ['project' => [$other->key, 'nothere']])
            ->expectsOutputToContain("Republished 1 project: {$other->key}.")
            ->expectsOutputToContain('Not published, or unknown: nothere.')
            ->assertFailed();

        $this->assertSame([1, 2], [$this->project->livePublication()->value('config_version'), $other->livePublication()->value('config_version')]);
    }

    #[Test]
    public function it_leaves_tcf_projects_to_their_own_command(): void
    {
        $this->syncVendorList();
        $this->inTeam(function (): void {
            $this->project->update(['privacy_policy_url' => 'https://example.com/privacy', 'theme' => self::TCF_THEME]);
            $this->project->tcfSetting()->forceCreate(['team_id' => $this->project->team_id, 'enabled' => true, 'vendors' => [8, 21, 755], 'publisher_country_code' => 'AT']);
        });
        $this->publish($this->project);
        $this->installRuntime();

        $this->artisan('projects:republish')
            ->expectsOutputToContain("Left alone, use tcf:republish for TCF: 1 project: {$this->project->key}.")
            ->assertSuccessful();

        $this->assertSame(2, $this->project->livePublication()->value('config_version'));
    }

    private function publish(Project $project): void
    {
        $this->inTeam(function () use ($project): void {
            $publish = app(Publish::class);
            $publication = $publish->request($project->refresh(), $this->admin);
            if ($publication->status === PublicationStatus::Pending) {
                $publish->approve($publication, $this->admin);
            }
        });
    }

    private function inTeam(callable $run): void
    {
        app(CurrentTeam::class)->run($this->project->team_id, $run(...));
    }

    /** An upgrade of crumb with another loader. */
    private function installRuntime(): void
    {
        $path = sys_get_temp_dir().'/crumb-runtime-'.bin2hex(random_bytes(4));
        File::copyDirectory(base_path('tests/Fixtures/runtime'), $path);
        File::put("{$path}/loader-opt-in.js", '/* the new runtime */');
        File::put("{$path}/loader-tcf.js", '/* the new runtime */');
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($path));
        config(['crumb.runtime_path' => $path]);
        app()->forgetInstance(RuntimeBuild::class);
    }
}
