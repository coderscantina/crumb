<?php

declare(strict_types=1);

namespace Tests\Feature\Teams;

use App\Jobs\DeliverWebhook;
use App\Models\Attachment;
use App\Models\Invite;
use App\Models\Membership;
use App\Models\Notification;
use App\Models\Role;
use App\Models\SavedView;
use App\Models\Team;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Support\CurrentTeam;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Kit\Reactive\Facades\Reactive;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Records\Gadget;
use Tests\TestCase;

/**
 * Alice owns team A, with every ability there. Team B is someone else's
 * agency. Every shipped query, mutation and endpoint that reads or writes
 * team data is tried against B from A: nothing of B is listed, and nothing
 * of B changes. Personal endpoints (account, sessions, tokens, inbox) are
 * keyed by the signed-in person, not by team, and are covered by their own
 * tests.
 */
final class CrossTeamTest extends TestCase
{
    use InteractsWithReactive;
    use RefreshDatabase;

    private const string HOOK = 'https://93.184.215.14/hooks';

    private User $alice;

    private Team $teamB;

    private User $bob;

    /** In A and in B, for what is per person and per team at once. */
    private User $dana;

    private Invite $inviteB;

    private WebhookEndpoint $endpointB;

    private Gadget $gadgetB;

    private Attachment $attachmentB;

    private SavedView $viewB;

    protected function setUp(): void
    {
        parent::setUp();

        Gadget::install();
        Storage::fake('local');
        Http::fake([self::HOOK => Http::response('ok')]);

        $this->alice = User::factory()->create(['name' => 'Alice', 'email' => 'alice@a.test']);
        $this->assignRole($this->alice, 'owner');
        $this->dana = User::factory()->create(['name' => 'Dana', 'email' => 'dana@both.test']);

        $this->teamB = Team::factory()->create(['name' => 'B']);
        $this->bob = User::factory()->create(['name' => 'Bob', 'email' => 'bob@b.test']);
        $this->assignRole($this->bob, 'owner', $this->teamB);
        $this->assignRole($this->dana, 'member', $this->teamB);
        $this->assignRole($this->dana, 'member');

        app(CurrentTeam::class)->run($this->teamB, function (): void {
            $this->inviteB = Invite::query()->create([
                'email' => 'guest@b.test',
                'role_id' => Role::byKey('member')->id,
                'invited_by' => $this->bob->id,
                'token_hash' => Invite::hashToken('token'),
                'expires_at' => now()->addWeek(),
            ]);
            $this->endpointB = WebhookEndpoint::query()->create(['url' => self::HOOK, 'events' => ['*'], 'secret' => WebhookEndpoint::generateSecret()]);
            $this->gadgetB = Gadget::query()->create(['name' => 'B gadget']);
            $this->attachmentB = $this->gadgetB->attachments()->create([
                'uploaded_by' => $this->bob->id,
                'disk' => 'local',
                'path' => 'attachments/b.txt',
                'name' => 'b.txt',
                'mime_type' => 'text/plain',
                'size' => 1,
            ]);
            $this->viewB = $this->dana->savedViews()->create(['scope' => 'people', 'name' => 'B view', 'params' => []]);
        });

        $this->actingAs($this->alice);
        $this->postJson('/auth/password/confirm', ['password' => 'password'])->assertOk();
    }

    #[Test]
    public function the_people_lists_and_the_export_hold_only_the_current_team(): void
    {
        $this->getJson('/api/users')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['email' => 'dana@both.test'])
            ->assertJsonMissing(['email' => 'bob@b.test']);

        $people = $this->postJson('/rq/query', ['query' => 'people.list', 'args' => ['viewerId' => $this->alice->id]])
            ->assertOk()
            ->json('result.data');
        $this->assertEqualsCanonicalizing(['alice@a.test', 'dana@both.test'], array_column($people, 'email'));

        $csv = $this->get('/api/people/export?format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('alice@a.test', $csv);
        $this->assertStringNotContainsString('bob@b.test', $csv);
        $this->assertStringNotContainsString('guest@b.test', $csv);
    }

    #[Test]
    public function a_person_only_in_another_team_cannot_be_seen_or_changed(): void
    {
        $this->patchJson("/api/users/{$this->bob->id}/role", ['role' => 'member'])->assertNotFound();
        $this->deleteJson("/api/users/{$this->bob->id}")->assertNotFound();
        $this->get("/api/users/{$this->bob->id}/avatar")->assertNotFound();
        $this->postJson('/rq/query', ['query' => 'audit.history', 'args' => ['type' => 'users', 'id' => $this->bob->id]])->assertForbidden();

        $this->assertRole($this->bob, 'owner', $this->teamB);
    }

    #[Test]
    public function a_person_in_both_teams_is_changed_only_in_this_one(): void
    {
        $this->patchJson("/api/users/{$this->dana->id}/role", ['role' => 'admin'])->assertOk();
        $this->deleteJson("/api/users/{$this->dana->id}")->assertNoContent();

        $this->assertDatabaseMissing('memberships', ['team_id' => $this->team()->id, 'user_id' => $this->dana->id]);
        $this->assertRole($this->dana, 'member', $this->teamB);
        $this->assertModelExists($this->dana);
    }

    #[Test]
    public function another_teams_invites_cannot_be_listed_resent_or_revoked(): void
    {
        $this->assertSame([], $this->getJson('/api/invites')->assertOk()->json('data'));
        $this->postJson("/api/invites/{$this->inviteB->id}/resend")->assertNotFound();
        $this->deleteJson("/api/invites/{$this->inviteB->id}")->assertNotFound();

        $this->postJson('/api/invites', ['email' => 'new@a.test', 'role' => 'member'])->assertCreated();

        $this->assertSame($this->team()->id, Invite::query()->withoutTeamScope()->where('email', 'new@a.test')->value('team_id'));
        $this->assertSame($this->inviteB->token_hash, Invite::query()->withoutTeamScope()->findOrFail($this->inviteB->id)->token_hash);
    }

    #[Test]
    public function another_teams_webhooks_cannot_be_read_or_changed_through_any_query_or_mutation(): void
    {
        $this->assertSame([], $this->postJson('/rq/query', ['query' => 'webhooks.list'])->assertOk()->json('result'));
        $this->assertSame([], $this->postJson('/rq/query', ['query' => 'webhooks.deliveries', 'args' => ['id' => $this->endpointB->id]])->assertOk()->json('result'));

        $id = ['id' => $this->endpointB->id];
        $this->mutate('webhooks.update', [...$id, 'url' => 'https://93.184.215.15/x', 'events' => ['*']])->assertNotFound();
        $this->mutate('webhooks.rotateSecret', $id)->assertNotFound();
        $this->mutate('webhooks.test', $id)->assertNotFound();
        $this->mutate('webhooks.delete', $id)->assertNotFound();

        $created = $this->mutate('webhooks.create', ['url' => self::HOOK, 'events' => ['*']])->assertOk()->json('result.endpoint.id');

        $stored = WebhookEndpoint::query()->withoutTeamScope()->findOrFail($this->endpointB->id);
        $this->assertSame(self::HOOK, $stored->url);
        $this->assertSame($this->endpointB->secret, $stored->secret);
        $this->assertSame(0, WebhookDelivery::query()->withoutTeamScope()->where('event', 'webhook.test')->count(), 'no test ping went out');
        $this->assertSame($this->team()->id, WebhookEndpoint::query()->withoutTeamScope()->findOrFail($created)->team_id);
    }

    #[Test]
    public function a_change_in_one_team_is_sent_to_that_teams_webhooks_only(): void
    {
        app(CurrentTeam::class)->run($this->team(), fn () => WebhookEndpoint::query()->create(['url' => self::HOOK, 'events' => ['*'], 'secret' => WebhookEndpoint::generateSecret()]));

        $gadget = Gadget::query()->create(['name' => 'A gadget']);

        $deliveries = WebhookDelivery::query()->withoutTeamScope()->where('event', 'gadgets.created')->get()
            ->filter(fn (WebhookDelivery $delivery): bool => $delivery->payload['data']['id'] === $gadget->id);
        $this->assertSame([$this->team()->id], $deliveries->pluck('team_id')->all());
        $this->assertNotContains($this->endpointB->id, $deliveries->pluck('webhook_endpoint_id')->all());
    }

    #[Test]
    public function another_teams_records_keep_their_history_and_files_to_themselves(): void
    {
        $record = ['type' => 'gadgets', 'id' => $this->gadgetB->id];

        // The row is out of reach, so the history falls back to the list gate
        // and finds no entries of this team for the id.
        $this->assertSame([], $this->postJson('/rq/query', ['query' => 'audit.history', 'args' => $record])->assertOk()->json('result'));
        $this->assertSame([], $this->postJson('/rq/query', ['query' => 'attachments.list', 'args' => $record])->assertOk()->json('result'));

        $this->get("/api/attachments/{$this->attachmentB->id}")->assertNotFound();
        $this->get("/api/attachments/{$this->attachmentB->id}/thumbnail")->assertNotFound();
        $this->deleteJson("/api/attachments/{$this->attachmentB->id}")->assertNotFound();
        // 403, the same answer as for an id that does not exist at all.
        $this->post('/api/attachments', [...$record, 'file' => $this->file()], ['Accept' => 'application/json'])->assertForbidden();

        $this->assertModelExists($this->attachmentB);
        $this->assertSame(1, Attachment::query()->withoutTeamScope()->count());
    }

    #[Test]
    public function saved_views_are_per_team_even_for_the_same_person(): void
    {
        $this->actingAs($this->dana);

        $this->assertSame([], $this->getJson('/api/account/views?scope=people')->assertOk()->json());
        $this->patchJson("/api/account/views/{$this->viewB->id}", ['name' => 'renamed'])->assertNotFound();
        $this->deleteJson("/api/account/views/{$this->viewB->id}")->assertNotFound();
        $this->assertSame('B view', SavedView::query()->withoutTeamScope()->findOrFail($this->viewB->id)->name);
    }

    #[Test]
    public function another_persons_inbox_stays_closed_to_queries_and_mutations(): void
    {
        $notification = Notification::factory()->create(['notifiable_id' => $this->bob->id]);
        $scope = ['userId' => $this->bob->id, 'ids' => [$notification->id]];

        $this->postJson('/rq/query', ['query' => 'notifications.list', 'args' => ['userId' => $this->bob->id]])->assertForbidden();
        $this->postJson('/rq/query', ['query' => 'notifications.summary', 'args' => ['userId' => $this->bob->id]])->assertForbidden();
        $this->mutate('notifications.markSeen', $scope)->assertForbidden();
        $this->mutate('notifications.archive', $scope)->assertForbidden();
        $this->mutate('notifications.restore', $scope)->assertForbidden();

        $this->assertNull($notification->refresh()->read_at);
        $this->assertNull($notification->archived_at);
    }

    #[Test]
    public function the_same_question_in_two_teams_is_two_computations_and_pushes_stay_home(): void
    {
        Reactive::fake();

        $mine = $this->actingAsSubscriber($this->alice, 'webhooks.list');
        $theirs = $this->actingAsSubscriber($this->bob, 'webhooks.list');
        $this->actingAs($this->alice);

        $this->assertNotSame($mine->computationKey, $theirs->computationKey);
        $this->assertSame([], Reactive::fake()->computation($mine)->decodedResult());
        $this->assertCount(1, Reactive::fake()->computation($theirs)->decodedResult());

        $this->mutate('webhooks.create', ['url' => self::HOOK, 'events' => ['*']])->assertOk();

        $pushedTo = array_map(fn (array $push): string => $push['subscription']->userId, Reactive::fake()->pushed('webhooks.list'));
        $this->assertSame([$this->alice->id], $pushedTo);
        $this->assertCount(1, Reactive::fake()->computation($theirs)->decodedResult(), 'B still sees only its own endpoint');
    }

    #[Test]
    public function a_queued_job_runs_in_the_team_that_dispatched_it(): void
    {
        config(['queue.default' => 'database']);

        app(CurrentTeam::class)->run($this->teamB, function (): void {
            $delivery = $this->endpointB->deliveries()->create(['event' => 'webhook.test', 'payload' => ['type' => 'webhook.test'], 'status' => WebhookDelivery::PENDING]);
            DeliverWebhook::dispatch($delivery->id);
        });

        // The worker starts with no team at all; the job finds its delivery
        // only because the team travelled with it.
        $this->post('/auth/logout');
        $this->artisan('queue:work', ['--once' => true, '--queue' => 'default'])->assertSuccessful();

        $this->assertSame(WebhookDelivery::SUCCEEDED, WebhookDelivery::query()->withoutTeamScope()->where('event', 'webhook.test')->sole()->status);
    }

    #[Test]
    public function an_access_token_reads_only_its_owners_current_team(): void
    {
        $token = $this->alice->createToken('agent', ['app.access', 'webhooks.manage'])->plainTextToken;
        $this->app['auth']->forgetGuards();

        $result = $this->withToken($token)->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => 'run_query', 'arguments' => (object) ['name' => 'webhooks.list', 'args' => (object) []]],
        ])->assertOk()->json('result');

        $this->assertFalse($result['isError']);
        $this->assertSame([], json_decode($result['content'][0]['text'], true));
    }

    #[Test]
    public function without_a_team_a_team_query_finds_nothing_and_a_new_row_needs_one(): void
    {
        $this->post('/auth/logout');
        app(CurrentTeam::class)->forget();

        $this->assertSame(0, WebhookEndpoint::query()->count(), 'no team means no rows, not every row');
        $this->assertSame(1, WebhookEndpoint::query()->withoutTeamScope()->count());
        $this->assertSame(0, Membership::query()->count());

        $this->expectException(QueryException::class);
        Gadget::query()->create(['name' => 'orphan']);
    }

    private function file(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('a.txt', 'a');
    }
}
