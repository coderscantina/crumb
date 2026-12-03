<?php

declare(strict_types=1);

namespace Tests\Feature\Tcf;

use App\Actions\Publishing\Publish;
use App\Actions\Publishing\WritePublication;
use App\Console\Commands\TcfRepublishCommand;
use App\Enums\ClientRights;
use App\Enums\PublicationStatus;
use App\Enums\SystemPublication;
use App\Models\Project;
use App\Models\Service;
use App\Models\User;
use App\Support\CurrentTeam;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\Concerns\SyncsVendorList;
use Tests\TestCase;

#[CoversClass(TcfRepublishCommand::class)]
final class TcfRepublishCommandTest extends TestCase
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
        $this->syncVendorList();

        // A TCF project the client approves: the republish needs no approval all the same.
        $this->project = $this->projectFor(ClientRights::Approve);
        app(CurrentTeam::class)->run($this->project->team_id, function (): void {
            $this->project->update(['privacy_policy_url' => 'https://example.com/privacy', 'theme' => self::TCF_THEME]);
            Service::factory()->in('marketing')->create(['project_id' => $this->project->id, 'key' => 'ads', 'tcf_vendor' => 21]);
            $this->project->tcfSetting()->forceCreate(['team_id' => $this->project->team_id, 'enabled' => true, 'vendors' => [8, 21, 755], 'publisher_country_code' => 'AT']);
            $publish = app(Publish::class);
            $publish->approve($publish->request($this->project->refresh(), $this->admin), $this->admin);
        });

        // The urgent fix: a new runtime, installed under a raised CMP version.
        $path = sys_get_temp_dir().'/crumb-runtime-'.bin2hex(random_bytes(4));
        File::copyDirectory(base_path('tests/Fixtures/runtime'), $path);
        File::put("{$path}/loader-tcf.js", '/* the urgent fix */');
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($path));
        config(['crumb.runtime_path' => $path, 'crumb.tcf.cmp_version' => 2]);
    }

    #[Test]
    public function a_dry_run_names_the_live_tcf_projects_and_writes_nothing(): void
    {
        $this->artisan('tcf:republish', ['--dry-run' => true])
            ->expectsOutputToContain("Would republish 1 TCF project: {$this->project->key}.")
            ->assertSuccessful();

        $this->assertSame(1, $this->project->livePublication()->value('config_version'));
    }

    #[Test]
    public function it_republishes_with_the_installed_runtime_without_approval_and_logs_each_project(): void
    {
        $log = Log::spy();

        $this->artisan('tcf:republish')
            ->expectsOutputToContain("Republished 1 TCF project: {$this->project->key}.")
            ->expectsOutputToContain('CMP version in the new TC strings: 2.')
            ->assertSuccessful();

        $live = $this->project->livePublication()->firstOrFail();
        $this->assertSame([PublicationStatus::Published, 2, 1, SystemPublication::TcfRepublished], [$live->status, $live->config_version, $live->scope_version, $live->system]);
        $this->assertStringEndsWith('/* the urgent fix */', (string) WritePublication::runtimeOf($this->project, 2));
        $log->shouldHaveReceived('info')->with('TCF project republished', Mockery::subset(['project' => $this->project->key, 'version' => 2, 'system' => 'tcf-republished', 'runtime' => 'installed', 'cmpVersion' => 2]))->once();
    }

    #[Test]
    public function it_does_nothing_without_a_cmp_id(): void
    {
        config(['crumb.tcf.cmp_id' => null]);

        $this->artisan('tcf:republish')->expectsOutputToContain('TCF is off')->assertSuccessful();

        $this->assertSame(1, $this->project->livePublication()->value('config_version'));
    }
}
