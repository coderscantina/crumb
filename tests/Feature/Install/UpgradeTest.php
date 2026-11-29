<?php

declare(strict_types=1);

namespace Tests\Feature\Install;

use App\Data\UpgradeData;
use App\Http\Controllers\Install\UpgradeController;
use App\Support\InstallState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * New code uploaded over a zip install (decision 0014): the recorded
 * version is older than the code's, and an owner runs the migrations.
 */
#[CoversClass(UpgradeController::class)]
#[CoversClass(UpgradeData::class)]
final class UpgradeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.version' => '2026.12.1-def5678']);
        app(InstallState::class)->write('2026.11.28-abc1234');
    }

    #[Test]
    public function an_owner_is_asked_and_running_it_records_the_new_version(): void
    {
        $this->createAndActAs(role: 'owner');

        $this->getJson('/auth/me')->assertOk()
            ->assertJsonPath('upgrade', ['from' => '2026.11.28-abc1234', 'to' => '2026.12.1-def5678', 'canRun' => true]);

        $this->postJson('/api/upgrade')->assertOk()->assertJsonPath('version', '2026.12.1-def5678');

        $this->assertSame('2026.12.1-def5678', app(InstallState::class)->recordedVersion());
        $this->getJson('/auth/me')->assertJsonPath('upgrade', null);
        $this->postJson('/api/upgrade')->assertConflict();
    }

    #[Test]
    public function an_admin_waits_for_an_owner(): void
    {
        $this->createAndActAs(role: 'admin');

        $this->getJson('/auth/me')->assertJsonPath('upgrade.canRun', false);
        $this->postJson('/api/upgrade')->assertForbidden();

        $this->assertSame('2026.11.28-abc1234', app(InstallState::class)->recordedVersion());
    }
}
