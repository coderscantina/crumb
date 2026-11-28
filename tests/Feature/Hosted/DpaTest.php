<?php

declare(strict_types=1);

namespace Tests\Feature\Hosted;

use App\Actions\Hosted\AcceptDpa;
use App\Http\Controllers\Hosted\DpaController;
use App\Http\Middleware\EnsureAppAccess;
use App\Models\DpaAcceptance;
use App\Models\Team;
use App\Models\User;
use App\Support\Hosted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The clickwrap DPA on hosted crumb (decision 0013): a team works only once
 * its owner has accepted the current version, and the acceptance records
 * which version, who and when.
 */
#[CoversClass(DpaController::class)]
#[CoversClass(AcceptDpa::class)]
#[CoversClass(EnsureAppAccess::class)]
#[CoversClass(Hosted::class)]
final class DpaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['crumb.hosted.enabled' => true, 'crumb.hosted.dpa_version' => '2026-11-draft']);
    }

    #[Test]
    public function a_team_without_the_dpa_sees_only_the_dpa_step_until_its_owner_accepts(): void
    {
        $this->travelTo('2026-11-28 09:30:00');
        $owner = $this->createAndActAs(role: 'owner');

        $this->getJson('/auth/me')->assertOk()->assertJsonPath('dpaRequired', true);
        $this->getJson('/api/invites')->assertForbidden()->assertJsonPath('error_code', 'DPA_REQUIRED');
        $this->postJson('/rq/subscribe', ['query' => 'projects.list', 'args' => ['clientId' => null]])->assertForbidden();

        $this->getJson('/auth/dpa')
            ->assertOk()
            ->assertJsonPath('version', '2026-11-draft')
            ->assertJsonPath('accepted', false)
            ->assertJsonPath('canAccept', true)
            ->assertJsonPath('team', $this->team()->name);
        $this->assertStringStartsWith('UNREVIEWED DRAFT BY CLAUDE FOR MIKE\'S EDIT, NOT YET IN FORCE.', (string) $this->getJson('/auth/dpa')->json('text'));

        $this->postJson('/auth/dpa', ['version' => '2026-11-draft'])->assertUnprocessable();
        $this->postJson('/auth/dpa', ['version' => '2026-11-draft', 'accept' => true])->assertNoContent();

        $acceptance = DpaAcceptance::query()->withoutTeamScope()->sole();
        $this->assertSame([$this->team()->id, $owner->id, '2026-11-draft', '2026-11-28 09:30:00'], [$acceptance->team_id, $acceptance->user_id, $acceptance->version, $acceptance->accepted_at->toDateTimeString()]);
        $this->getJson('/auth/me')->assertJsonPath('dpaRequired', false);
        $this->getJson('/api/invites')->assertOk();
    }

    #[Test]
    public function only_an_owner_accepts_and_only_the_version_shown(): void
    {
        $this->createAndActAs(role: 'admin');
        $this->getJson('/auth/dpa')->assertJsonPath('canAccept', false);
        $this->postJson('/auth/dpa', ['version' => '2026-11-draft', 'accept' => true])->assertForbidden();

        $this->createAndActAs(role: 'owner');
        $this->postJson('/auth/dpa', ['version' => '2025-01', 'accept' => true])->assertUnprocessable();
        $this->assertSame(0, DpaAcceptance::query()->withoutTeamScope()->count());
    }

    #[Test]
    public function a_new_dpa_version_asks_again_and_keeps_the_earlier_acceptance(): void
    {
        $this->createAndActAs(role: 'owner');
        $this->postJson('/auth/dpa', ['version' => '2026-11-draft', 'accept' => true])->assertNoContent();

        config(['crumb.hosted.dpa_version' => 'next']);
        $this->getJson('/api/invites')->assertForbidden()->assertJsonPath('error_code', 'DPA_REQUIRED');
        $this->assertSame(['2026-11-draft'], DpaAcceptance::query()->withoutTeamScope()->pluck('version')->all());
    }

    #[Test]
    public function one_team_accepting_does_not_open_another_and_the_step_shows_the_current_team_only(): void
    {
        $owner = $this->createAndActAs(role: 'owner');
        $this->postJson('/auth/dpa', ['version' => '2026-11-draft', 'accept' => true])->assertNoContent();

        $other = Team::factory()->create(['name' => 'Other agency']);
        $this->assignRole($owner, 'member', $other);
        $this->actingAs($owner);

        $this->getJson('/auth/dpa')->assertJsonPath('team', 'Other agency')->assertJsonPath('accepted', false)->assertJsonPath('canAccept', false);
        $this->getJson('/api/invites')->assertForbidden()->assertJsonPath('error_code', 'DPA_REQUIRED');
        $this->postJson('/auth/dpa', ['version' => '2026-11-draft', 'accept' => true])->assertForbidden();
        $this->assertSame([$this->team()->id], DpaAcceptance::query()->withoutTeamScope()->pluck('team_id')->all());
    }

    #[Test]
    public function a_self_hosted_install_has_no_dpa_step(): void
    {
        config(['crumb.hosted.enabled' => false]);
        $this->createAndActAs(User::factory()->create(), 'owner');

        $this->getJson('/auth/me')->assertJsonPath('dpaRequired', false);
        $this->getJson('/api/invites')->assertOk();
        $this->getJson('/auth/dpa')->assertNotFound();
    }
}
