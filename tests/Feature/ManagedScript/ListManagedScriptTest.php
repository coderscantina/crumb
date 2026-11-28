<?php

declare(strict_types=1);

namespace Tests\Feature\ManagedScript;

use App\Models\ManagedScript;
use App\Queries\ManagedScript\ListManagedScript;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Facades\Reactive;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(ListManagedScript::class)]
final class ListManagedScriptTest extends TestCase
{
    use InteractsWithReactive;
    use RefreshDatabase;

    #[Test]
    public function it_lists_the_scripts_of_the_project_only(): void
    {
        $this->createAndActAs(role: 'member');
        $script = ManagedScript::factory()->create(['team_id' => $this->team()->id]);
        ManagedScript::factory()->create(['team_id' => $this->team()->id]);

        $result = $this->postJson('/rq/subscribe', ['query' => 'managedScripts.list', 'args' => ['projectId' => $script->project_id]])->assertOk()->json('result');

        $this->assertEquals([['id' => $script->id, 'serviceId' => $script->service_id, 'template' => 'google-analytics', 'parameters' => ['measurementId' => 'G-TEST123456'], 'version' => 1]], $result);
    }

    #[Test]
    public function a_new_script_pushes_the_new_list(): void
    {
        $user = $this->createAndActAs(role: 'member');
        $script = ManagedScript::factory()->create(['team_id' => $this->team()->id]);
        Reactive::fake();
        $this->actingAsSubscriber($user, 'managedScripts.list', ['projectId' => $script->project_id]);

        $this->mutate('managedScripts.create', ['projectId' => $script->project_id, 'template' => 'hotjar', 'parameters' => ['siteId' => '1234567']])->assertOk();

        Reactive::assertPushed('managedScripts.list', fn (mixed $result) => array_column($result, 'template') === ['google-analytics', 'hotjar']);
    }
}
