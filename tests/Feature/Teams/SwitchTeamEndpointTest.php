<?php

declare(strict_types=1);

namespace Tests\Feature\Teams;

use App\Http\Controllers\Teams\SwitchTeamController;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(SwitchTeamController::class)]
final class SwitchTeamEndpointTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_member_of_two_teams_switches_and_gets_the_role_they_have_there(): void
    {
        $user = $this->createAndActAs(role: 'member');
        $agency = Team::factory()->create(['name' => 'Agency']);
        $this->assignRole($user, 'admin', $agency);
        $this->assignRole($user, 'member');

        $this->getJson('/auth/me')->assertJsonPath('team.id', $this->team()->id)->assertJsonPath('user.role', 'member');

        $this->postJson('/api/teams/switch', ['teamId' => $agency->id])
            ->assertOk()
            ->assertJsonPath('name', 'Agency');

        $this->getJson('/auth/me')
            ->assertJsonPath('team.id', $agency->id)
            ->assertJsonPath('user.role', 'admin')
            ->assertJsonCount(2, 'teams');
        $this->assertSame($agency->id, $user->refresh()->current_team_id);
    }

    #[Test]
    public function a_team_the_user_is_not_in_is_a_404_and_changes_nothing(): void
    {
        $user = $this->createAndActAs(role: 'owner');
        $other = Team::factory()->create();
        $this->assignRole(User::factory()->create(), 'owner', $other);

        $this->postJson('/api/teams/switch', ['teamId' => $other->id])->assertNotFound();
        $this->postJson('/api/teams/switch', ['teamId' => 'not-a-ulid'])->assertUnprocessable();

        $this->assertSame($this->team()->id, $user->refresh()->current_team_id);
    }
}
