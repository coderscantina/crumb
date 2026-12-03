<?php

declare(strict_types=1);

namespace Tests\Feature\Publishing;

use App\Actions\Publishing\CompileProject;
use App\Actions\Publishing\Publish;
use App\Actions\Publishing\WritePublication;
use App\Console\Commands\PublishPointersCommand;
use App\Enums\ClientRights;
use App\Enums\PublicationStatus;
use App\Models\Category;
use App\Models\ManagedScript;
use App\Models\Membership;
use App\Models\Project;
use App\Models\Publication;
use App\Models\Service;
use App\Models\Team;
use App\Models\User;
use App\Mutations\Project\ApprovePublication;
use App\Mutations\Project\PublishProject;
use App\Mutations\Project\RejectPublication;
use App\Notifications\ApprovalRequestedNotification;
use App\Notifications\PublishApprovedNotification;
use App\Notifications\PublishDeclinedNotification;
use App\Notifications\PublishedWithoutApprovalNotification;
use App\Services\Auth\AuthorizationService;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(CompileProject::class)]
#[CoversClass(WritePublication::class)]
#[CoversClass(Publish::class)]
#[CoversClass(PublishPointersCommand::class)]
#[CoversClass(PublishProject::class)]
#[CoversClass(ApprovePublication::class)]
#[CoversClass(RejectPublication::class)]
#[CoversClass(ApprovalRequestedNotification::class)]
#[CoversClass(PublishApprovedNotification::class)]
#[CoversClass(PublishDeclinedNotification::class)]
#[CoversClass(PublishedWithoutApprovalNotification::class)]
final class PublishTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;

    private Filesystem $disk;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->disk = $this->fakePublishing();
        $this->admin = $this->createAndActAs(role: 'admin');
    }

    #[Test]
    public function a_publish_writes_the_project_file_the_pointer_the_ui_chunk_and_a_locale_file_per_locale(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        Service::factory()->create(['project_id' => $project->id, 'key' => 'ga4', 'hosts' => ['tags.localhost']]);

        $this->mutate('projects.publish', ['id' => $project->id])
            ->assertOk()
            ->assertJsonPath('result.status', 'published')
            ->assertJsonPath('result.configVersion', 1)
            ->assertJsonPath('result.scopeVersion', 1);

        $key = $project->key;
        $versioned = (string) $this->disk->get("p_{$key}.v1.js");
        $this->assertSame($versioned, $this->disk->get("p_{$key}.js"));
        $this->assertStringEndsWith(file_get_contents(base_path('tests/Fixtures/runtime/loader-opt-in.js')), $versioned);
        $this->assertTrue($this->disk->exists('crumb-ui.0123456789.js'));
        $this->assertTrue($this->disk->exists('crumb-cookies.0123456789.js'));
        $this->assertTrue($this->disk->exists('crumb-button.0123456789.js'));

        $config = json_decode($this->configIn($versioned), true);
        $this->assertSame($key, $config['project']);
        $this->assertSame(self::PUBLISH_URL."/l/{$key}.v1/", $config['locales']['base']);
        $this->assertSame(['necessary', 'functional', 'analytics', 'marketing'], array_column($config['categories'], 'key'));
        $this->assertSame([['key' => 'ga4', 'category' => 'analytics']], array_map(fn (array $s): array => ['key' => $s['key'], 'category' => $s['category']], $config['services']));
        $this->assertArrayNotHasKey('scripts', $config, 'a project without managed scripts publishes none');

        foreach (['de', 'en'] as $locale) {
            $texts = json_decode((string) $this->disk->get("l/{$key}.v1/{$locale}.json"), true);
            $this->assertSame($locale, $texts['locale']);
            $this->assertFalse($texts['reviewed'], 'the shipped drafts are unreviewed');
            $this->assertSame(['ga4'], array_keys($texts['services']));
        }
    }

    #[Test]
    public function the_pointer_moves_only_once_the_publication_commits_and_the_command_moves_it_again(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $this->mutate('projects.publish', ['id' => $project->id])->assertOk();
        $key = $project->key;
        $v1 = (string) $this->disk->get("p_{$key}.v1.js");

        // A publish whose transaction rolls back leaves its versioned file as a gap and the pointer on version 1.
        try {
            DB::transaction(function () use ($project): never {
                app(Publish::class)->request($project, $this->admin);
                $this->assertSame((string) $this->disk->get("p_{$project->key}.v1.js"), $this->disk->get("p_{$project->key}.js"), 'not before the commit');

                throw new RuntimeException('rolled back');
            });
        } catch (RuntimeException) {
        }

        $this->assertTrue($this->disk->exists("p_{$key}.v2.js"));
        $this->assertSame($v1, $this->disk->get("p_{$key}.js"));
        $this->assertSame([1], $project->publications()->pluck('config_version')->all());

        $this->mutate('projects.publish', ['id' => $project->id])->assertOk()->assertJsonPath('result.configVersion', 3);
        $this->assertSame($this->disk->get("p_{$key}.v3.js"), $this->disk->get("p_{$key}.js"));

        $this->disk->put("p_{$key}.js", $v1);
        $this->artisan('publish:pointers', ['project' => [$key]])->assertSuccessful();
        $this->assertSame($this->disk->get("p_{$key}.v3.js"), $this->disk->get("p_{$key}.js"));
    }

    #[Test]
    public function managed_scripts_are_published_with_their_parameters_filled_in_the_order_they_were_added(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $this->mutate('managedScripts.create', ['projectId' => $project->id, 'template' => 'google-analytics', 'parameters' => ['measurementId' => 'G-ABC1234567']])->assertOk();
        $this->mutate('managedScripts.create', ['projectId' => $project->id, 'template' => 'fathom', 'parameters' => ['siteId' => 'ABCDEFG']])->assertOk();
        // Stored before its template tightened: left out rather than published half filled.
        ManagedScript::factory()->create(['team_id' => $project->team_id, 'service_id' => $project->services()->value('id'), 'parameters' => ['measurementId' => 'UA-1-1']]);

        $this->mutate('projects.publish', ['id' => $project->id])->assertOk()->assertJsonPath('result.scopeVersion', 1);

        $file = $this->configIn((string) $this->disk->get("p_{$project->key}.v1.js"));
        $this->assertSame([], $this->schemaErrors('Config', $file));
        $this->assertSame([
            ['service' => 'google-analytics', 'src' => 'https://www.googletagmanager.com/gtag/js?id=G-ABC1234567'],
            ['service' => 'google-analytics', 'inline' => "window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','G-ABC1234567');"],
            ['service' => 'fathom', 'src' => 'https://cdn.usefathom.com/script.js', 'attributes' => ['data-site' => 'ABCDEFG']],
        ], json_decode($file, true)['scripts']);
        $this->assertSame(['analytics_storage'], array_column(json_decode($file, true)['services'], 'consentMode', 'key')['google-analytics']);

        // A managed script for a service visitors already agreed to asks nobody again.
        $this->mutate('managedScripts.create', ['projectId' => $project->id, 'template' => 'google-analytics', 'parameters' => ['measurementId' => 'G-SECOND1234']])->assertOk();
        $this->mutate('projects.publish', ['id' => $project->id])->assertOk()->assertJsonPath('result.scopeVersion', 1);
    }

    #[Test]
    public function every_published_config_and_locale_file_validates_against_the_schema(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $project->update([
            'imprint_url' => 'https://example.com/imprint',
            'cookie_domain' => 'example.com',
            'policy_regions' => ['EEA' => 'opt-in', 'US-CA' => 'opt-out'],
            'theme' => ['layout' => 'bar', 'position' => 'bottom', 'tokens' => ['primary' => '#0f6b5c', 'radius' => '4px'], 'css' => '.title { letter-spacing: 0; }', 'settingsButton' => 'edge-left', 'settingsButtonMargin' => [0, 96], 'settingsButtonIcon' => 'cookie', 'languageSwitcher' => true, 'serviceSwitches' => false],
            'texts' => ['de' => ['banner.title' => 'Datenschutz']],
        ]);
        Service::factory()->create(['project_id' => $project->id, 'key' => 'ga4', 'consent_mode' => ['analytics_storage'], 'storage' => [['type' => 'local', 'key' => '_ga*']]]);
        Service::factory()->in('necessary')->create(['project_id' => $project->id, 'key' => 'session', 'hosts' => [], 'cookies' => [['name' => 'sid', 'retentionDays' => null]]]);
        Category::factory()->create(['project_id' => $project->id, 'key' => 'social']);

        $this->mutate('projects.publish', ['id' => $project->id])->assertOk();
        // An empty project too: no services, nothing but defaults, and a privacy link, which publishes nothing.
        $empty = $this->projectFor(ClientRights::Edit);
        $empty->update(['theme' => [...$empty->theme, 'settingsButton' => 'link']]);
        $this->mutate('projects.publish', ['id' => $empty->id])->assertOk();

        $configs = 0;
        $locales = 0;
        foreach ($this->disk->allFiles() as $file) {
            if (preg_match('/^p_[a-z0-9]+(\.v\d+)?\.js$/', $file) === 1) {
                $this->assertSame([], $this->schemaErrors('Config', $this->configIn((string) $this->disk->get($file))), $file);
                $configs++;
            } elseif (str_ends_with($file, '.json')) {
                $this->assertSame([], $this->schemaErrors('LocaleFile', (string) $this->disk->get($file)), $file);
                $locales++;
            }
        }

        $this->assertSame(4, $configs, 'two versioned files and two pointers');
        $config = $this->configIn((string) $this->disk->get("p_{$project->key}.v1.js"));
        $this->assertStringContainsString('"cookieDomain":"example.com"', $config);
        $this->assertStringContainsString('"settingsButton":"edge-left","settingsButtonMargin":[0,96],"settingsButtonIcon":"cookie"', $config);
        $this->assertStringContainsString('"languageSwitcher":true,"serviceSwitches":false', $config);
        $this->assertStringNotContainsString('serviceSwitches', $this->configIn((string) $this->disk->get("p_{$empty->key}.v1.js")), 'on is the default and is left out');
        $this->assertStringNotContainsString('cookieDomain', $this->configIn((string) $this->disk->get("p_{$empty->key}.v1.js")), 'both fields are optional');
        $this->assertStringNotContainsString('settingsButton', $this->configIn((string) $this->disk->get("p_{$empty->key}.v1.js")));
        $this->assertNotSame([], $this->schemaErrors('Config', '{"schema":1}'), 'the validator rejects what the schema rejects');
        $this->assertSame(4, $locales, 'de and en for both projects');
    }

    #[Test]
    public function a_text_only_change_raises_the_version_but_not_the_scope_version(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        Service::factory()->create(['project_id' => $project->id]);
        $this->mutate('projects.publish', ['id' => $project->id])->assertJsonPath('result.scopeVersion', 1);

        $this->mutate('projects.updateTexts', ['id' => $project->id, 'version' => $project->fresh()?->version, 'locale' => 'en', 'texts' => ['banner.title' => 'Cookies, briefly']])->assertOk();
        $this->mutate('projects.updateTheme', ['id' => $project->id, 'version' => $project->fresh()?->version, 'layout' => 'modal', 'position' => 'center', 'tokens' => [], 'css' => ''])->assertOk();

        $this->mutate('projects.publish', ['id' => $project->id])
            ->assertJsonPath('result.configVersion', 2)
            ->assertJsonPath('result.scopeVersion', 1);

        $config = json_decode($this->configIn((string) $this->disk->get("p_{$project->key}.js")), true);
        $this->assertSame([2, 1], [$config['version'], $config['scopeVersion']]);
        $this->assertSame('Cookies, briefly', json_decode((string) $this->disk->get("l/{$project->key}.v2/en.json"), true)['banner']['title']);
    }

    #[Test]
    public function adding_a_service_raises_the_scope_version(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $this->mutate('projects.publish', ['id' => $project->id])->assertJsonPath('result.scopeVersion', 1);

        Service::factory()->create(['project_id' => $project->id, 'key' => 'ga4']);

        $this->mutate('projects.publish', ['id' => $project->id])
            ->assertJsonPath('result.configVersion', 2)
            ->assertJsonPath('result.scopeVersion', 2);
    }

    #[Test]
    public function moving_a_service_or_adding_a_category_raises_the_scope_version_and_removing_one_does_not(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $service = Service::factory()->create(['project_id' => $project->id]);
        $this->mutate('projects.publish', ['id' => $project->id]);

        $service->update(['category_id' => $project->categories()->where('key', 'marketing')->value('id')]);
        $this->mutate('projects.publish', ['id' => $project->id])->assertJsonPath('result.scopeVersion', 2);

        Category::factory()->create(['project_id' => $project->id, 'key' => 'social']);
        $this->mutate('projects.publish', ['id' => $project->id])->assertJsonPath('result.scopeVersion', 3);

        $service->delete();
        $this->mutate('projects.publish', ['id' => $project->id])
            ->assertJsonPath('result.configVersion', 4)
            ->assertJsonPath('result.scopeVersion', 3);
    }

    #[Test]
    public function a_version_whose_file_exists_is_never_written_again(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        // Left behind by a publish whose transaction did not commit.
        $this->disk->put("p_{$project->key}.v1.js", 'cached somewhere forever');

        $this->mutate('projects.publish', ['id' => $project->id])->assertJsonPath('result.configVersion', 2);

        $this->assertSame('cached somewhere forever', $this->disk->get("p_{$project->key}.v1.js"));
    }

    #[Test]
    public function a_missing_privacy_policy_blocks_the_publish(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $project->update(['privacy_policy_url' => null]);

        $this->mutate('projects.publish', ['id' => $project->id])->assertUnprocessable()->assertJsonValidationErrors('project');

        $this->assertSame([], $this->disk->allFiles());
    }

    #[Test]
    public function for_a_client_that_approves_a_publish_waits_and_approval_writes_what_was_requested(): void
    {
        $project = $this->projectFor(ClientRights::Approve);
        $this->mutate('projects.publish', ['id' => $project->id])->assertJsonPath('result.status', 'pending');
        $this->assertSame([], $this->disk->allFiles());

        // A change after the request is not part of what the client approves.
        Service::factory()->create(['project_id' => $project->id, 'key' => 'later']);
        $pending = Publication::query()->sole();

        // The client's preview shows the request as it was made, also on a first publish, and names it.
        $this->actingAs($this->clientPerson($project->client));
        $preview = $this->postJson('/rq/subscribe', ['query' => 'projects.preview', 'args' => ['projectId' => $project->id]])->assertOk();
        $this->assertSame($pending->id, $preview->json('result.pendingId'));
        $this->assertSame([], $preview->json('result.pending.config.services'));
        $this->assertSame(['later'], array_column($preview->json('result.config.services'), 'key'));
        $this->assertSame([], $preview->json('result.pendingChanges'));

        $this->actingAs($this->clientPerson($project->client));
        $this->mutate('projects.approve', ['id' => $pending->id])
            ->assertOk()
            ->assertJsonPath('result.status', 'published')
            ->assertJsonPath('result.configVersion', 1);

        $config = json_decode($this->configIn((string) $this->disk->get("p_{$project->key}.js")), true);
        $this->assertSame([], $config['services']);
        $this->assertNotNull($pending->fresh()?->decided_by);
    }

    #[Test]
    public function a_rejected_publish_writes_nothing_and_a_new_request_supersedes_a_waiting_one(): void
    {
        $project = $this->projectFor(ClientRights::Approve);
        $this->mutate('projects.publish', ['id' => $project->id]);
        $this->mutate('projects.publish', ['id' => $project->id]);

        [$first, $second] = Publication::query()->orderBy('id')->get()->all();
        $this->assertSame(PublicationStatus::Superseded, $first->status);

        $this->actingAs($this->clientPerson($project->client));
        $this->mutate('projects.approve', ['id' => $first->id])->assertUnprocessable();
        $this->mutate('projects.reject', ['id' => $second->id])->assertJsonPath('result.status', 'rejected');

        $this->assertSame([], $this->disk->allFiles());
        $this->assertNull(Project::query()->with('livePublication')->find($project->id)?->livePublication);
    }

    #[Test]
    public function a_waiting_publish_asks_the_clients_people_and_their_decision_goes_back_to_who_asked(): void
    {
        Notification::fake();
        $project = $this->projectFor(ClientRights::Approve);
        $approver = $this->clientPerson($project->client);
        $other = $this->clientPerson($this->projectFor(ClientRights::Approve)->client);
        $this->actingAs($this->admin);

        $first = $this->mutate('projects.publish', ['id' => $project->id])->json('result.id');

        Notification::assertSentTo($approver, ApprovalRequestedNotification::class, function (ApprovalRequestedNotification $notification) use ($approver, $project): bool {
            $this->assertSame(['database', 'mail'], $notification->via($approver), 'inbox and mail go out together');
            $this->assertSame(['projectId' => $project->id, 'project' => $project->name, 'version' => 1, 'name' => $this->admin->name], $notification->toArray($approver));
            $this->assertStringEndsWith("/projects/{$project->id}", (string) $notification->toMail($approver)->actionUrl);

            return true;
        });
        Notification::assertNotSentTo([$other, $this->admin], ApprovalRequestedNotification::class);

        $this->actingAs($approver);
        $this->mutate('projects.reject', ['id' => $first, 'reason' => '   '])->assertOk()->assertJsonPath('result.declineReason', null);
        $this->actingAs($this->admin);
        $second = $this->mutate('projects.publish', ['id' => $project->id])->json('result.id');
        $this->actingAs($approver);
        $this->mutate('projects.approve', ['id' => $second])->assertOk();

        Notification::assertSentToTimes($this->admin, PublishDeclinedNotification::class, 1);
        Notification::assertSentTo($this->admin, PublishDeclinedNotification::class, fn (PublishDeclinedNotification $notification): bool => ! array_key_exists('reason', $notification->toArray($this->admin)));
        Notification::assertSentTo($this->admin, PublishApprovedNotification::class, function (PublishApprovedNotification $notification) use ($approver, $project): bool {
            $this->assertSame(['projectId' => $project->id, 'project' => $project->name, 'version' => 1, 'name' => $approver->name], $notification->toArray($this->admin));

            return true;
        });
        Notification::assertNotSentTo($approver, PublishApprovedNotification::class);
    }

    #[Test]
    public function a_decision_does_not_reach_someone_who_can_no_longer_see_the_project(): void
    {
        Notification::fake();
        $project = $this->projectFor(ClientRights::Approve);
        $approver = $this->clientPerson($project->client);
        [$removed, $moved] = User::factory()->count(2)->create()->all();
        $this->assignRole($removed, 'admin');
        $this->assignRole($moved, 'admin');
        $elsewhere = $this->projectFor(ClientRights::Approve)->client;

        foreach ([$removed, $moved] as $requester) {
            $this->actingAs($requester);
            $id = $this->mutate('projects.publish', ['id' => $project->id])->json('result.id');
            $membership = Membership::query()->withoutTeamScope()->where('user_id', $requester->id);
            // Gone from the team, or now one of another client's people, while the request waits.
            $requester->is($removed) ? $membership->delete() : $membership->update(['client_id' => $elsewhere->id]);
            app(AuthorizationService::class)->invalidateUser($requester);
            $this->actingAs($approver);
            $this->mutate('projects.reject', ['id' => $id, 'reason' => 'Not yet'])->assertOk();
        }

        Notification::assertNotSentTo([$removed, $moved], PublishDeclinedNotification::class);
    }

    #[Test]
    public function a_waiting_publish_asks_nobody_of_another_team(): void
    {
        Notification::fake();
        $project = $this->projectFor(ClientRights::Approve);
        $approver = $this->clientPerson($project->client);
        $otherTeam = Team::factory()->create();
        $outsiders = [$this->clientPerson($this->projectFor(ClientRights::Approve, $otherTeam)->client), User::factory()->create()];
        $this->assignRole($outsiders[1], 'owner', $otherTeam);
        $this->actingAs($this->admin);

        $this->mutate('projects.publish', ['id' => $project->id])->assertJsonPath('result.status', 'pending');

        Notification::assertSentTo($approver, ApprovalRequestedNotification::class);
        Notification::assertNotSentTo($outsiders, ApprovalRequestedNotification::class);
    }

    #[Test]
    public function a_decline_reason_is_kept_in_the_history_and_goes_to_who_asked(): void
    {
        Notification::fake();
        $project = $this->projectFor(ClientRights::Approve);
        $approver = $this->clientPerson($project->client);
        $this->actingAs($this->admin);
        $id = $this->mutate('projects.publish', ['id' => $project->id])->json('result.id');
        $this->actingAs($approver);

        $this->mutate('projects.reject', ['id' => $id, 'reason' => str_repeat('a', 1001)])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $reason = "The Maps entry is wrong, see [this](https://example.test).\n<b>Please</b> fix it.";
        $this->mutate('projects.reject', ['id' => $id, 'reason' => " {$reason} "])->assertOk()->assertJsonPath('result.declineReason', $reason);
        $this->postJson('/rq/subscribe', ['query' => 'projects.publications', 'args' => ['projectId' => $project->id]])->assertJsonPath('result.0.declineReason', $reason);

        Notification::assertSentTo($this->admin, PublishDeclinedNotification::class, function (PublishDeclinedNotification $notification) use ($reason): bool {
            $this->assertSame($reason, $notification->toArray($this->admin)['reason']);
            $mail = $notification->toMail($this->admin);
            $html = (string) $mail->render();
            $this->assertStringContainsString('see [this](https://example.test). &lt;b&gt;Please&lt;/b&gt; fix it.', $html);
            $this->assertStringNotContainsString('href="https://example.test"', $html);

            return true;
        });
    }

    #[Test]
    public function a_reason_asks_every_visitor_again_and_waits_for_the_client(): void
    {
        $project = $this->projectFor(ClientRights::Approve);
        $approver = $this->clientPerson($project->client);
        $approve = function (string $id) use ($approver): void {
            $this->actingAs($approver);
            $this->mutate('projects.approve', ['id' => $id])->assertOk();
            $this->actingAs($this->admin);
        };
        $this->actingAs($this->admin);
        $approve($this->mutate('projects.publish', ['id' => $project->id])->json('result.id'));

        // Nothing else changed, which alone would go live without the client.
        $this->mutate('projects.publish', ['id' => $project->id, 'askAgainReason' => str_repeat('a', 1001)])->assertUnprocessable();
        $reason = 'The banner named the wrong company.';
        $id = $this->mutate('projects.publish', ['id' => $project->id, 'askAgainReason' => $reason])
            ->assertJsonPath('result.status', 'pending')
            ->assertJsonPath('result.askAgainReason', $reason)
            ->json('result.id');
        $this->postJson('/rq/subscribe', ['query' => 'projects.preview', 'args' => ['projectId' => $project->id]])
            ->assertJsonPath('result.asksAgain', false)
            ->assertJsonPath('result.pendingAsksAgain', true);

        $approve($id);
        $live = $project->livePublication()->firstOrFail();
        $this->assertSame([2, 2], [$live->config_version, $live->scope_version]);
        $this->assertStringContainsString('"scopeVersion":2', $this->configIn((string) $this->disk->get("p_{$project->key}.js")));

        // Without a reason the next publish keeps the visitors' choices.
        $this->mutate('projects.publish', ['id' => $project->id])->assertJsonPath('result.scopeVersion', 2);
    }

    #[Test]
    public function a_publish_no_visitor_would_notice_goes_live_without_approval_and_tells_the_client_afterwards(): void
    {
        Notification::fake();
        $project = $this->projectFor(ClientRights::Approve);
        $approver = $this->clientPerson($project->client);
        $this->actingAs($this->admin);
        $first = $this->mutate('projects.publish', ['id' => $project->id])->json('result.id');
        $this->actingAs($approver);
        $this->mutate('projects.approve', ['id' => $first])->assertOk();
        $this->actingAs($this->admin);

        // What an upgrade does: the same project, compiled into new files.
        $this->mutate('projects.publish', ['id' => $project->id])
            ->assertJsonPath('result.status', 'published')
            ->assertJsonPath('result.configVersion', 2);

        Notification::assertSentTo($approver, PublishedWithoutApprovalNotification::class, function (PublishedWithoutApprovalNotification $notification) use ($approver): bool {
            $this->assertSame(['database'], $notification->via($approver), 'inbox only unless they choose mail');
            $this->assertSame(2, $notification->toArray($approver)['version']);

            return true;
        });

        // Anything a visitor would notice still waits.
        $project->update(['texts' => ['en' => ['banner.title' => 'Cookies, briefly']]]);
        $this->mutate('projects.publish', ['id' => $project->id])->assertJsonPath('result.status', 'pending');
        Notification::assertSentToTimes($approver, PublishedWithoutApprovalNotification::class, 1);
        Notification::assertSentToTimes($approver, ApprovalRequestedNotification::class, 2);
    }

    #[Test]
    public function only_a_project_with_microsoft_uet_services_gets_the_uet_code_after_the_loader(): void
    {
        $runtime = base_path('tests/Fixtures/runtime/');
        $project = $this->projectFor(ClientRights::ReadOnly);
        $this->mutate('projects.publish', ['id' => $project->id])->assertOk();
        $this->assertStringEndsWith(";\n".file_get_contents("{$runtime}loader-opt-in.js"), (string) $this->disk->get("p_{$project->key}.v1.js"));
        $this->assertArrayNotHasKey('uet', json_decode($this->configIn((string) $this->disk->get("p_{$project->key}.v1.js")), true));

        $this->mutate('managedScripts.create', ['projectId' => $project->id, 'template' => 'microsoft-ads', 'parameters' => ['tagId' => '12345678']])->assertOk();
        Service::factory()->create(['project_id' => $project->id, 'key' => 'own-uet', 'hosts' => ['bat.bing.com']]);
        Service::factory()->create(['project_id' => $project->id, 'key' => 'other', 'hosts' => ['tags.localhost']]);
        $this->mutate('projects.publish', ['id' => $project->id])->assertOk();

        $file = (string) $this->disk->get("p_{$project->key}.v2.js");
        $this->assertStringEndsWith(";\n".file_get_contents("{$runtime}loader-opt-in.js")."\n".file_get_contents("{$runtime}uet.js"), $file);
        $this->assertSame([], $this->schemaErrors('Config', $this->configIn($file)));
        $this->assertEqualsCanonicalizing(['microsoft-ads', 'own-uet'], json_decode($this->configIn($file), true)['uet']);
    }
}
