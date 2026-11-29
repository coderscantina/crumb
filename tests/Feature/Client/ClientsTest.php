<?php

declare(strict_types=1);

namespace Tests\Feature\Client;

use App\Data\MeData;
use App\Enums\ClientRights;
use App\Models\Client;
use App\Models\Invite;
use App\Models\Membership;
use App\Mutations\Client\CreateClient;
use App\Mutations\Client\DeleteClient;
use App\Mutations\Client\InviteClient;
use App\Mutations\Client\UpdateClient;
use App\Notifications\InviteNotification;
use App\Queries\Client\ListClients;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(CreateClient::class)]
#[CoversClass(UpdateClient::class)]
#[CoversClass(DeleteClient::class)]
#[CoversClass(InviteClient::class)]
#[CoversClass(ListClients::class)]
#[CoversClass(MeData::class)]
final class ClientsTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;

    #[Test]
    public function admins_manage_clients_and_members_only_see_them(): void
    {
        $this->createAndActAs(role: 'admin');
        $created = $this->mutate('clients.create', ['name' => 'Bakery', 'rights' => 'approve'])->assertOk()->json('result');
        $this->mutate('clients.update', ['id' => $created['id'], 'version' => 1, 'name' => 'Bakery Ltd.', 'rights' => 'edit'])->assertJsonPath('result.rights', 'edit');
        $this->mutate('clients.update', ['id' => $created['id'], 'version' => 1, 'name' => 'Stale', 'rights' => 'edit'])->assertStatus(409);

        $this->createAndActAs(role: 'member');
        $this->postJson('/rq/subscribe', ['query' => 'clients.list'])->assertOk()->assertJsonPath('result.0.name', 'Bakery Ltd.');
        $this->mutate('clients.create', ['name' => 'Nope'])->assertForbidden();
        $this->mutate('clients.delete', ['id' => $created['id']])->assertForbidden();
    }

    #[Test]
    public function a_client_with_projects_is_not_deleted_and_an_empty_one_takes_its_people_along(): void
    {
        $this->createAndActAs(role: 'admin');
        $project = $this->projectFor(ClientRights::ReadOnly);
        $empty = Client::factory()->create();
        $person = $this->clientPerson($empty);
        $this->actingAs($this->user);

        $this->mutate('clients.delete', ['id' => $project->client_id])->assertJsonValidationErrors('id');
        $this->mutate('clients.delete', ['id' => $empty->id])->assertOk();

        $this->assertFalse(Membership::query()->withoutTeamScope()->where('user_id', $person->id)->exists());
        $this->assertNotNull($person->fresh(), 'the account stays');
    }

    #[Test]
    public function an_invited_person_joins_as_one_of_the_clients_people(): void
    {
        Notification::fake();
        $this->createAndActAs(role: 'admin');
        $client = Client::factory()->rights(ClientRights::Approve)->create();

        $this->mutate('clients.invite', ['clientId' => $client->id, 'email' => 'owner@bakery.test'])
            ->assertOk()
            ->assertJsonPath('result.role', 'client');
        $this->postJson('/rq/subscribe', ['query' => 'clients.list'])
            ->assertJsonPath('result.0.invites.0.email', 'owner@bakery.test')
            ->assertJsonPath('result.0.invites.0.expired', false)
            ->assertJsonCount(0, 'result.0.people');

        $token = null;
        Notification::assertSentTo(new AnonymousNotifiable, InviteNotification::class, function (InviteNotification $notification, array $channels, AnonymousNotifiable $notifiable) use (&$token): bool {
            $url = $notification->toMail($notifiable)->actionUrl;
            $token = substr($url, strrpos($url, 'token=') + 6);

            return true;
        });
        $invite = Invite::query()->sole();
        $this->assertSame($client->id, $invite->client_id);

        $this->app['auth']->forgetGuards();
        $this->postJson("/api/invites/{$invite->id}/accept", ['token' => $token, 'name' => 'Bea Baker', 'password' => 'a-long-password-1', 'password_confirmation' => 'a-long-password-1'])->assertSuccessful();

        $membership = Membership::query()->withoutTeamScope()->where('client_id', $client->id)->sole();
        $this->assertSame('client', $membership->role->key);

        $this->actingAs($this->user);
        $this->postJson('/rq/subscribe', ['query' => 'clients.list'])
            ->assertJsonCount(0, 'result.0.invites')
            ->assertJsonPath('result.0.people.0.name', 'Bea Baker');

        $this->actingAs($membership->user);
        $this->getJson('/auth/me')->assertOk()
            ->assertJsonPath('client.id', $client->id)
            ->assertJsonPath('client.rights', 'approve');
        $this->postJson('/rq/subscribe', ['query' => 'clients.list'])->assertForbidden();
    }

    #[Test]
    public function the_client_role_is_never_given_from_the_people_page(): void
    {
        $this->createAndActAs(role: 'admin');

        $this->postJson('/api/invites', ['email' => 'x@example.test', 'role' => 'client'])->assertJsonValidationErrors('role');
        $this->getJson('/api/roles')->assertOk()->assertJsonMissing(['key' => 'client']);
    }
}
