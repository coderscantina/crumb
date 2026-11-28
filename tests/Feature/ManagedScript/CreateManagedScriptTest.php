<?php

declare(strict_types=1);

namespace Tests\Feature\ManagedScript;

use App\Actions\Projects\AddCatalogService;
use App\Enums\ClientRights;
use App\Models\ManagedScript;
use App\Models\Service;
use App\Mutations\ManagedScript\CreateManagedScript;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Facades\Reactive;
use Kit\Reactive\Invalidation\Invalidate;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(CreateManagedScript::class)]
#[CoversClass(AddCatalogService::class)]
final class CreateManagedScriptTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;

    #[Test]
    public function it_adds_the_script_and_brings_its_catalogue_service_along_in_one_commit(): void
    {
        $this->createAndActAs(role: 'member');
        $project = $this->projectFor(ClientRights::ReadOnly);
        Reactive::fake();

        $batches = Reactive::capturingInvalidations(function () use ($project): void {
            $this->mutate('managedScripts.create', ['projectId' => $project->id, 'template' => 'google-analytics', 'parameters' => ['measurementId' => 'G-ABC1234567']])
                ->assertOk()
                ->assertJsonPath('result.template', 'google-analytics')
                ->assertJsonPath('result.parameters.measurementId', 'G-ABC1234567');
        });

        $service = Service::query()->where('project_id', $project->id)->sole();
        $this->assertSame(['google-analytics', 'google-analytics', 'analytics', ['analytics_storage']], [$service->key, $service->catalog_key, $service->category->key, $service->consent_mode]);
        $this->assertDatabaseHas('managed_scripts', ['team_id' => $this->team()->id, 'project_id' => $project->id, 'service_id' => $service->id]);

        // One batch, not one job per row: the runner dispatches after commit.
        $this->assertCount(1, $batches);
        $this->assertInstanceOf(Invalidate::class, $batches[0]);
        $this->assertEqualsCanonicalizing(['audit_entries', 'managed_scripts', 'services'], array_values(array_unique(array_column($batches[0]->changes, 'table'))));
    }

    #[Test]
    public function it_runs_with_the_service_the_project_already_added_from_the_catalogue(): void
    {
        $this->createAndActAs(role: 'member');
        $project = $this->projectFor(ClientRights::ReadOnly);
        $service = Service::factory()->in('marketing')->create(['project_id' => $project->id, 'key' => 'ga', 'catalog_key' => 'google-analytics']);

        $this->mutate('managedScripts.create', ['projectId' => $project->id, 'template' => 'google-analytics', 'parameters' => ['measurementId' => 'G-ABC1234567']])
            ->assertOk()
            ->assertJsonPath('result.serviceId', $service->id);

        $this->assertDatabaseCount('services', 1);
    }

    #[Test]
    public function parameters_that_do_not_fit_the_template_are_refused_and_nothing_is_written(): void
    {
        $this->createAndActAs(role: 'member');
        $project = $this->projectFor(ClientRights::ReadOnly);
        $create = fn (string $template, array $parameters) => $this->mutate('managedScripts.create', ['projectId' => $project->id, 'template' => $template, 'parameters' => $parameters]);

        $create('google-analytics', ['measurementId' => "G-1');alert(1);//"])->assertUnprocessable()->assertJsonValidationErrors('parameters.measurementId');
        $create('google-analytics', [])->assertUnprocessable()->assertJsonValidationErrors('parameters.measurementId');
        $create('google-analytics', ['measurementId' => 'G-ABC1234567', 'extra' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('parameters.extra');
        $create('no-such-template', [])->assertUnprocessable()->assertJsonValidationErrors('template');

        $this->assertDatabaseCount('managed_scripts', 0);
        $this->assertDatabaseCount('services', 0);
    }

    #[Test]
    public function a_service_with_the_catalogue_key_that_was_added_by_hand_is_not_taken_over(): void
    {
        $this->createAndActAs(role: 'member');
        $project = $this->projectFor(ClientRights::ReadOnly);
        Service::factory()->create(['project_id' => $project->id, 'key' => 'hotjar', 'catalog_key' => null]);

        $this->mutate('managedScripts.create', ['projectId' => $project->id, 'template' => 'hotjar', 'parameters' => ['siteId' => '1234567']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('template');

        $this->assertSame(0, ManagedScript::query()->count());
    }
}
