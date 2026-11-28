<?php

declare(strict_types=1);

namespace Tests\Feature\ManagedScript;

use App\Models\ManagedScript;
use App\Models\Service;
use App\Mutations\ManagedScript\DeleteManagedScript;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(DeleteManagedScript::class)]
final class DeleteManagedScriptTest extends TestCase
{
    use InteractsWithReactive;
    use RefreshDatabase;

    #[Test]
    public function it_removes_the_script_and_keeps_its_service(): void
    {
        $this->createAndActAs(role: 'member');
        $script = ManagedScript::factory()->create(['team_id' => $this->team()->id]);

        $this->mutate('managedScripts.delete', ['id' => $script->id])->assertOk();

        $this->assertDatabaseCount('managed_scripts', 0);
        $this->assertNotNull(Service::query()->find($script->service_id));
    }

    #[Test]
    public function a_service_takes_its_scripts_with_it(): void
    {
        $this->createAndActAs(role: 'member');
        $script = ManagedScript::factory()->create(['team_id' => $this->team()->id]);

        $this->mutate('services.delete', ['id' => $script->service_id])->assertOk();

        $this->assertDatabaseCount('managed_scripts', 0);
    }
}
