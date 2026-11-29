<?php

declare(strict_types=1);

namespace Tests\Feature\Project;

use App\Enums\ClientRights;
use App\Models\Project;
use App\Mutations\Project\SetTemplateProject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(SetTemplateProject::class)]
final class SetTemplateProjectTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;

    #[Test]
    public function a_team_has_one_template_which_the_project_list_marks(): void
    {
        $this->createAndActAs(role: 'member');
        $first = Project::factory()->create(['name' => 'a']);
        $second = Project::factory()->create(['name' => 'b']);

        $this->mutate('projects.setTemplate', ['id' => $first->id, 'template' => true])->assertOk()->assertJsonPath('result.isTemplate', true);
        $this->mutate('projects.setTemplate', ['id' => $second->id, 'template' => true])->assertOk();

        $this->postJson('/rq/subscribe', ['query' => 'projects.list', 'args' => ['clientId' => null]])
            ->assertOk()
            ->assertJsonPath('result.0.isTemplate', false)
            ->assertJsonPath('result.1.isTemplate', true);

        $this->mutate('projects.setTemplate', ['id' => $first->id, 'template' => false])->assertOk();
        $this->assertSame($second->id, $this->team()->fresh()?->template_project_id, 'unmarking another project leaves the template');

        $second->delete();
        $this->assertNull($this->team()->fresh()->template_project_id);
    }

    #[Test]
    public function a_clients_person_cannot_set_the_template(): void
    {
        $project = $this->projectFor(ClientRights::Edit);
        $this->actingAs($this->clientPerson($project->client));

        $this->mutate('projects.setTemplate', ['id' => $project->id, 'template' => true])->assertForbidden();
        $this->assertNull($this->team()->fresh()?->template_project_id);
    }
}
