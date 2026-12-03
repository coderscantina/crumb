<?php

declare(strict_types=1);

namespace Tests\Feature\Tcf;

use App\Actions\Publishing\Publish;
use App\Actions\Publishing\WritePublication;
use App\Actions\Tcf\RepublishTcfProjects;
use App\Enums\ClientRights;
use App\Enums\PublicationStatus;
use App\Enums\SystemPublication;
use App\Models\Project;
use App\Models\Publication;
use App\Models\Service;
use App\Models\Team;
use App\Models\User;
use App\Support\CurrentTeam;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\Concerns\SyncsVendorList;
use Tests\TestCase;

#[CoversClass(RepublishTcfProjects::class)]
final class RepublishTcfProjectsTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;
    use SyncsVendorList;

    private Filesystem $disk;

    private Project $project;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->disk = $this->fakePublishing();
        $this->admin = $this->createAndActAs(role: 'admin');
        $this->syncVendorList();
        $this->project = $this->tcfProject(ClientRights::Approve);
    }

    /** A published TCF project: vendors 8, 21 and 755, the ads service on 21. */
    private function tcfProject(ClientRights $rights, ?Team $team = null): Project
    {
        $project = $this->projectFor($rights, $team);

        return app(CurrentTeam::class)->run($project->team_id, function () use ($project): Project {
            $project->update(['privacy_policy_url' => 'https://example.com/privacy', 'theme' => self::TCF_THEME]);
            Service::factory()->in('marketing')->create(['project_id' => $project->id, 'key' => 'ads', 'tcf_vendor' => 21]);
            $project->tcfSetting()->forceCreate(['team_id' => $project->team_id, 'enabled' => true, 'vendors' => [8, 21, 755], 'publisher_country_code' => 'AT']);
            $this->publish($project);

            return $project;
        });
    }

    /** Published as the agency, and approved where the client approves. */
    private function publish(Project $project): void
    {
        $publish = app(Publish::class);
        $publication = $publish->request($project->refresh(), $this->admin);
        if ($publication->status === PublicationStatus::Pending) {
            $publish->approve($publication, $this->admin);
        }
    }

    /**
     * A new list from IAB, fetched once the cached one has expired.
     *
     * @param  array<string, mixed>  $changes
     */
    private function newList(array $changes): void
    {
        $this->travel(2)->hours();
        $this->fakeIab(['vendorListVersion' => 173, ...$changes]);
        $this->artisan('tcf:sync')->expectsOutputToContain('Stored Global Vendor List version 173')->assertSuccessful();
    }

    /** A newer runtime build installed beside the one the project was published with; answers what a TCF project file runs. */
    private function installNewRuntime(): string
    {
        $path = sys_get_temp_dir().'/crumb-runtime-'.bin2hex(random_bytes(4));
        File::copyDirectory(base_path('tests/Fixtures/runtime'), $path);
        File::put("{$path}/loader-tcf.js", '/* the next release */');
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($path));
        config(['crumb.runtime_path' => $path]);

        return File::get("{$path}/tcf-stub.js")."\n/* the next release */";
    }

    /** @return array<string, mixed> */
    private function live(Project $project): array
    {
        $file = (string) $this->disk->get("p_{$project->key}.js");

        return json_decode($this->configIn($file), true);
    }

    #[Test]
    public function a_new_vendor_list_republishes_the_tcf_part_as_a_system_publication_without_approval(): void
    {
        // An unpublished edit, which the system publication leaves alone.
        $this->project->update(['imprint_url' => 'https://example.com/imprint']);

        $this->newList([]);

        $live = $this->project->livePublication()->firstOrFail();
        $this->assertSame([2, 1, SystemPublication::VendorList, null], [$live->config_version, $live->scope_version, $live->system, $live->requested_by]);
        $config = $this->live($this->project);
        $this->assertSame([2, 173, [8, 21, 755]], [$config['version'], $config['tcf']['gvlVersion'], $config['tcf']['vendors']]);
        $this->assertSame([], $this->schemaErrors('Config', $this->configIn((string) $this->disk->get("p_{$this->project->key}.v2.js"))));
        $english = json_decode((string) $this->disk->get("l/{$this->project->key}.v2/en.json"), true);
        $this->assertArrayNotHasKey('imprint', $english['links'], 'the edit stays unpublished');
        $this->assertSame([8, 21, 755], array_column($english['tcf']['vendors'], 'id'));

        $history = $this->postJson('/rq/subscribe', ['query' => 'projects.publications', 'args' => ['projectId' => $this->project->id]])->assertOk()->json('result');
        $this->assertSame(['vendor-list', null], array_column($history, 'system'));
    }

    #[Test]
    public function a_new_policy_version_asks_again_and_a_vendor_that_left_the_list_leaves_its_services(): void
    {
        $vendors = $this->fixtureGvl('vendor-list.json')['vendors'];
        $vendors['21']['deletedDate'] = '2026-11-01T00:00:00Z';

        $this->newList(['tcfPolicyVersion' => 6, 'vendors' => $vendors]);

        $live = $this->project->livePublication()->firstOrFail();
        $this->assertSame([2, 2], [$live->config_version, $live->scope_version]);
        $config = $this->live($this->project);
        $this->assertSame([6, [8, 755]], [$config['tcf']['policyVersion'], $config['tcf']['vendors']]);
        $this->assertSame([null], array_column($config['services'], 'tcfVendor'));
    }

    #[Test]
    public function every_team_is_republished_and_a_waiting_request_moves_to_the_new_list(): void
    {
        $other = $this->tcfProject(ClientRights::Edit, Team::factory()->create());
        $this->project->update(['imprint_url' => 'https://example.com/imprint']);
        $pending = app(Publish::class)->request($this->project->refresh(), $this->admin);
        $this->assertSame(PublicationStatus::Pending, $pending->status);

        $this->newList([]);

        $this->assertSame(173, $this->live($other)['tcf']['gvlVersion']);
        $this->assertSame(SystemPublication::VendorList, Publication::query()->withoutTeamScope()->where('project_id', $other->id)->orderByDesc('config_version')->firstOrFail()->system);
        $pending->refresh();
        $this->assertSame([PublicationStatus::Pending, 173], [$pending->status, $pending->config->tcf->gvlVersion]);
        $this->assertSame('https://example.com/imprint', $pending->locales->en->links->imprint, 'the request keeps what it asks for');
    }

    #[Test]
    public function a_project_without_tcf_live_is_left_alone(): void
    {
        $this->project->tcfSetting()->update(['enabled' => false]);
        $this->publish($this->project);
        $this->assertSame(2, $this->project->livePublication()->value('config_version'));

        $this->newList([]);

        $this->assertSame(2, $this->project->livePublication()->value('config_version'));
    }

    #[Test]
    public function a_new_vendor_list_keeps_the_runtime_the_live_version_was_published_with(): void
    {
        $published = WritePublication::runtimeOf($this->project, 1);
        $this->installNewRuntime();

        $this->newList([]);

        $live = $this->project->livePublication()->firstOrFail();
        $this->assertSame([2, SystemPublication::VendorList], [$live->config_version, $live->system]);
        $this->assertNotNull($published);
        $this->assertSame($published, WritePublication::runtimeOf($this->project, 2), 'the upgrade waits for a new CMP version');
        $this->assertSame(173, $this->live($this->project)['tcf']['gvlVersion']);
    }

    #[Test]
    public function a_raised_cmp_version_ships_the_installed_runtime_and_the_history_says_so(): void
    {
        $installed = $this->installNewRuntime();
        config(['crumb.tcf.cmp_version' => 2]);

        $this->travel(2)->hours();
        $this->fakeIab(['vendorListVersion' => 173]);
        $this->artisan('tcf:sync')
            ->expectsOutputToContain("With the installed runtime, since CRUMB_TCF_CMP_VERSION changed: {$this->project->key}.")
            ->assertSuccessful();

        $live = $this->project->livePublication()->firstOrFail();
        $this->assertSame([2, SystemPublication::CmpVersion], [$live->config_version, $live->system]);
        $this->assertSame($installed, WritePublication::runtimeOf($this->project, 2));
        $this->assertSame(2, $this->live($this->project)['tcf']['cmpVersion']);
    }

    #[Test]
    public function a_project_whose_live_file_is_gone_is_named_and_left_as_it_is(): void
    {
        $this->disk->delete("p_{$this->project->key}.v1.js");

        $this->travel(2)->hours();
        $this->fakeIab(['vendorListVersion' => 173]);
        $this->artisan('tcf:sync')->expectsOutputToContain("Not republished: {$this->project->key}")->assertFailed();

        $this->assertSame(1, $this->project->livePublication()->value('config_version'));

        // The next run tries again with the list unchanged, here with the installed runtime once the operator raised the CMP version.
        config(['crumb.tcf.cmp_version' => 2]);
        $this->artisan('tcf:sync')->expectsOutputToContain('Global Vendor List unchanged at version 173')->expectsOutputToContain('Republished 1 TCF project')->assertSuccessful();
        $this->assertSame([2, 173], [$this->project->livePublication()->value('config_version'), $this->live($this->project)['tcf']['gvlVersion']]);

        // A project on the current list is left alone.
        $this->artisan('tcf:sync')->expectsOutputToContain('Republished 0 TCF projects')->assertSuccessful();
        $this->assertSame(2, $this->project->livePublication()->value('config_version'));
    }

    #[Test]
    public function a_banner_experiments_variant_files_keep_their_tcf_texts(): void
    {
        $live = $this->project->livePublication()->firstOrFail();
        $locales = $live->locales;
        $locales->{'b/en'} = $locales->en;
        $live->locales = $locales;
        $live->save();

        $this->newList([]);

        $variant = json_decode((string) $this->disk->get("l/{$this->project->key}.v2/b/en.json"), true);
        $this->assertSame([8, 21, 755], array_column($variant['tcf']['vendors'], 'id'));
    }
}
