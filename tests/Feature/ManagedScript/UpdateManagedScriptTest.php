<?php

declare(strict_types=1);

namespace Tests\Feature\ManagedScript;

use App\Models\ManagedScript;
use App\Mutations\ManagedScript\UpdateManagedScript;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(UpdateManagedScript::class)]
final class UpdateManagedScriptTest extends TestCase
{
    use InteractsWithReactive;
    use RefreshDatabase;

    #[Test]
    public function it_changes_the_parameters_against_the_version_the_form_read(): void
    {
        $this->createAndActAs(role: 'member');
        $script = ManagedScript::factory()->create(['team_id' => $this->team()->id]);

        $this->mutate('managedScripts.update', ['id' => $script->id, 'version' => 1, 'parameters' => ['measurementId' => 'G-NEW1234567']])
            ->assertOk()
            ->assertJsonPath('result.parameters.measurementId', 'G-NEW1234567')
            ->assertJsonPath('result.version', 2);

        // The form still holds version 1: the row moved, so it answers with the current one.
        $this->mutate('managedScripts.update', ['id' => $script->id, 'version' => 1, 'parameters' => ['measurementId' => 'G-OLD1234567']])
            ->assertConflict();

        $this->assertSame(['measurementId' => 'G-NEW1234567'], $script->fresh()?->parameters);
    }

    #[Test]
    public function a_value_that_does_not_fit_the_template_is_refused(): void
    {
        $this->createAndActAs(role: 'member');
        $script = ManagedScript::factory()->create(['team_id' => $this->team()->id]);

        $this->mutate('managedScripts.update', ['id' => $script->id, 'version' => 1, 'parameters' => ['measurementId' => 'UA-1234-1']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('parameters.measurementId');

        $this->assertSame(['measurementId' => 'G-TEST123456'], $script->fresh()?->parameters);
    }
}
