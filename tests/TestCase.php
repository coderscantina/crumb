<?php

declare(strict_types=1);

namespace Tests;

use App\Actions\Roles\SyncRoles;
use App\Models\Membership;
use App\Models\Role;
use App\Models\Team;
use App\Models\User;
use App\Services\Auth\AuthorizationService;
use App\Support\CurrentTeam;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Sleep;
use Kit\Reactive\Invalidation\ChangeBuffer;

abstract class TestCase extends BaseTestCase
{
    protected User $user;

    /** The team createAndActAs() and assignRole() put people in, made on first use. */
    private ?Team $team = null;

    private bool $booted = false;

    /**
     * Setup markers are real files on the storage volume; the registration
     * latch in particular is written by any test that exercises the gate with
     * an account present. Redirect them into a testing directory and clear
     * them per test so nothing leaks into the working tree or between tests.
     */
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'kit.setup.state_path' => storage_path('app/testing/setup/install-state.json'),
            'kit.setup.registration_closed_path' => storage_path('app/testing/setup/registration-closed'),
        ]);

        $this->clearSetupMarkers();

        // Nothing in a test waits for the wall clock; Sleep moves Carbon instead.
        Sleep::fake(syncWithCarbon: true);

        // RefreshDatabase holds one transaction open for the whole test, so
        // without this every write looks like it is inside a transaction that
        // never commits and no invalidation is ever dispatched.
        app(ChangeBuffer::class)->setBaseTransactionLevel(DB::transactionLevel());

        $this->booted = true;
    }

    protected function tearDown(): void
    {
        // A test skipped in setUp() never booted the app.
        if ($this->booted) {
            $this->clearSetupMarkers();
        }

        parent::tearDown();
    }

    private function clearSetupMarkers(): void
    {
        File::deleteDirectory(storage_path('app/testing'));
    }

    /**
     * Switching users inside one test needs a clean slate: the sanctum request
     * guard caches the resolved user for the life of the container, and the
     * array session carries the previous user's password hash, which
     * AuthenticateSession would treat as a hijacked session.
     *
     * @param  Authenticatable  $user
     * @param  string|null  $guard
     */
    public function actingAs($user, $guard = null): static
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        app(CurrentTeam::class)->forget();

        return parent::actingAs($user, $guard);
    }

    protected function seedRoles(): void
    {
        app(SyncRoles::class)->execute();
    }

    protected function createAndActAs(?User $user = null, ?string $role = null): User
    {
        $this->user = $user ?? User::factory()->create();

        if ($role !== null) {
            $this->assignRole($this->user, $role);
        }

        $this->actingAs($this->user);

        return $this->user;
    }

    protected function team(): Team
    {
        return $this->team ??= Team::factory()->create();
    }

    /** Gives the user a role in a team, the test's team by default, and opens the app there. */
    protected function assignRole(User $user, string $roleKey, ?Team $team = null): void
    {
        if (! Role::query()->where('key', $roleKey)->exists()) {
            $this->seedRoles();
        }

        $team ??= $this->team();

        Membership::query()->withoutTeamScope()->updateOrCreate(
            ['team_id' => $team->id, 'user_id' => $user->id],
            ['role_id' => Role::byKey($roleKey)->id],
        );

        $user->current_team_id = $team->id;
        $user->save();
        $user->unsetRelation('role');

        app(CurrentTeam::class)->forget();
        app(AuthorizationService::class)->invalidateUser($user);
    }

    protected function assertRole(User $user, string $roleKey, ?Team $team = null): void
    {
        $this->assertDatabaseHas('memberships', [
            'team_id' => ($team ?? $this->team())->id,
            'user_id' => $user->id,
            'role_id' => Role::byKey($roleKey)->id,
        ]);
    }
}
