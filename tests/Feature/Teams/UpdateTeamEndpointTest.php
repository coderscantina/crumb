<?php

declare(strict_types=1);

namespace Tests\Feature\Teams;

use App\Http\Controllers\Teams\UpdateTeamController;
use App\Models\Client;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(UpdateTeamController::class)]
final class UpdateTeamEndpointTest extends TestCase
{
    use PublishesProjects;
    use RefreshDatabase;

    #[Test]
    public function an_owner_renames_the_team_the_app_is_open_in(): void
    {
        $this->createAndActAs(role: 'owner');

        $this->postJson('/api/teams/update', ['name' => 'Studio North'])
            ->assertOk()
            ->assertJsonPath('id', $this->team()->id)
            ->assertJsonPath('name', 'Studio North');

        $this->getJson('/auth/me')->assertJsonPath('team.name', 'Studio North');
    }

    #[Test]
    public function an_invalid_payload_is_a_422_and_writes_nothing(): void
    {
        $this->createAndActAs(role: 'owner');
        $name = $this->team()->name;

        $this->postJson('/api/teams/update', [])->assertUnprocessable();
        $this->postJson('/api/teams/update', ['name' => ''])->assertUnprocessable();

        $this->assertSame($name, $this->team()->refresh()->name);
    }

    #[Test]
    public function only_the_owner_role_may_rename(): void
    {
        $name = $this->team()->name;

        foreach (['admin', 'member'] as $role) {
            $this->createAndActAs(role: $role);
            $this->postJson('/api/teams/update', ['name' => 'Taken over'])->assertForbidden();
        }

        $this->assertSame($name, $this->team()->refresh()->name);
    }

    #[Test]
    public function a_clients_person_cannot_rename_the_agency(): void
    {
        $name = $this->team()->name;
        $client = Client::factory()->create(['team_id' => $this->team()->id]);
        $this->actingAs($this->clientPerson($client));

        $this->postJson('/api/teams/update', ['name' => 'Taken over'])->assertForbidden();

        $this->assertSame($name, $this->team()->refresh()->name);
    }

    #[Test]
    public function owning_one_team_renames_no_other(): void
    {
        $user = $this->createAndActAs(role: 'owner');
        $other = Team::factory()->create(['name' => 'Other agency']);
        // A member there, and that is the team the app is open in.
        $this->assignRole($user, 'member', $other);

        $this->postJson('/api/teams/update', ['name' => 'Taken over'])->assertForbidden();
        // Naming a team in the payload reaches nothing either.
        $this->postJson('/api/teams/switch', ['teamId' => $this->team()->id])->assertOk();
        $this->postJson('/api/teams/update', ['name' => 'Mine', 'teamId' => $other->id])->assertOk();

        $this->assertSame('Other agency', $other->refresh()->name);
        $this->assertSame('Mine', $this->team()->refresh()->name);
    }
}
