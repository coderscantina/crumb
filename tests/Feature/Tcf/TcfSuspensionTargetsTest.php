<?php

declare(strict_types=1);

namespace Tests\Feature\Tcf;

use App\Enums\ClientRights;
use App\Models\Project;
use App\Models\TcfSetting;
use App\Models\Team;
use App\Queries\TcfSuspension\TargetsTcfSuspension;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Facades\Reactive;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

/** What the operator's suspension screen offers: the TCF projects of every team (G3). */
#[CoversClass(TargetsTcfSuspension::class)]
final class TcfSuspensionTargetsTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;

    private function tcf(Project $project, bool $enabled = true): TcfSetting
    {
        $setting = new TcfSetting(['project_id' => $project->id, 'enabled' => $enabled, 'vendors' => [755], 'publisher_country_code' => 'AT']);
        $setting->team_id = $project->team_id;
        $setting->save();

        return $setting;
    }

    #[Test]
    public function root_sees_the_tcf_projects_of_every_team_and_a_change_pushes(): void
    {
        $root = $this->createAndActAs(role: 'admin');
        $root->is_root = true;
        $root->save();
        $own = $this->projectFor(ClientRights::Edit);
        $other = $this->projectFor(ClientRights::Edit, Team::factory()->create(['name' => 'Another agency']));
        $this->tcf($own);
        $this->tcf($other);
        $this->tcf($this->projectFor(ClientRights::Edit), enabled: false);

        $result = $this->postJson('/rq/subscribe', ['query' => 'tcfSuspensions.targets'])->assertOk()->json('result');
        $this->assertEqualsCanonicalizing([$own->id, $other->id], array_column($result, 'projectId'));
        $this->assertContains('Another agency', array_column($result, 'teamName'));

        Reactive::fake();
        $this->actingAsSubscriber($root, 'tcfSuspensions.targets');
        $third = $this->projectFor(ClientRights::Edit);
        $this->tcf($third);
        Reactive::assertPushed('tcfSuspensions.targets', fn (mixed $result): bool => in_array($third->id, array_column($result, 'projectId'), true));
    }

    #[Test]
    public function only_root_lists_them(): void
    {
        $this->createAndActAs(role: 'owner');

        $this->postJson('/rq/subscribe', ['query' => 'tcfSuspensions.targets'])->assertForbidden();
    }
}
