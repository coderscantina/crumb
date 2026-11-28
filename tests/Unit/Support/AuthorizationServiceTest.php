<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Models\Membership;
use App\Models\Role;
use App\Models\Team;
use App\Models\User;
use App\Services\Auth\AuthorizationService;
use App\Support\CurrentTeam;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(AuthorizationService::class)]
final class AuthorizationServiceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_answers_from_the_users_role_in_the_current_team(): void
    {
        $member = User::factory()->create();
        $admin = User::factory()->create();
        $this->assignRole($member, 'member');
        $this->assignRole($admin, 'admin');
        $service = app(AuthorizationService::class);
        $this->actingAs($member);

        $this->assertTrue($service->can($member, 'app.access'));
        $this->assertFalse($service->can($member, 'users.manage'));
        $this->assertTrue($service->can($admin, 'users.manage'));
        $this->assertFalse($service->can($admin, 'roles.manage'));
    }

    #[Test]
    public function a_user_without_a_role_has_nothing_and_root_has_everything(): void
    {
        $service = app(AuthorizationService::class);

        $this->assertFalse($service->can(User::factory()->create(), 'app.access'));
        $this->assertTrue($service->can(User::factory()->root()->create(), 'anything.at_all'));
    }

    #[Test]
    public function a_role_in_one_team_grants_nothing_in_another(): void
    {
        $user = User::factory()->create();
        $other = Team::factory()->create();
        $this->assignRole($user, 'admin');
        $service = app(AuthorizationService::class);

        $this->assertTrue($service->can($user, 'users.manage', $this->team()));
        $this->assertFalse($service->can($user, 'app.access', $other));
        $this->assertFalse($service->can($user, 'app.access'), 'outside a request there is no current team');
        $this->assertTrue(app(CurrentTeam::class)->run($this->team(), fn () => $service->can($user, 'users.manage')));
        $this->assertFalse(app(CurrentTeam::class)->run($other, fn () => $service->can($user, 'app.access')));
    }

    #[Test]
    public function a_role_change_is_visible_after_invalidation(): void
    {
        $user = User::factory()->create();
        $this->assignRole($user, 'member');
        $service = app(AuthorizationService::class);

        $this->assertFalse($service->can($user, 'users.view', $this->team()));

        Membership::query()->withoutTeamScope()->where('user_id', $user->id)->update(['role_id' => Role::byKey('admin')->id]);

        $this->assertFalse($service->can($user, 'users.view', $this->team()), 'cached graph still answers');

        $service->invalidateUser($user);

        $this->assertTrue($service->can($user, 'users.view', $this->team()));
    }

    #[Test]
    public function sync_roles_drops_abilities_the_registry_does_not_know(): void
    {
        config(['abilities.roles.member.abilities' => ['app.access', 'made.up']]);

        $this->seedRoles();

        $this->assertSame(['app.access'], Role::byKey('member')->abilities);
    }
}
