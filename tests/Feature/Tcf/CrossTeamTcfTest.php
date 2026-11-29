<?php

declare(strict_types=1);

namespace Tests\Feature\Tcf;

use App\Enums\ClientRights;
use App\Models\Service;
use App\Models\TcfSetting;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Registry\Catalog;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\Concerns\SyncsVendorList;
use Tests\TestCase;

/**
 * Decision 0003: an admin of team A reads nothing of team B's TCF settings
 * and changes nothing there. Every `tcfSettings.*` operation is listed; a
 * new one without a case fails the test.
 */
final class CrossTeamTcfTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;
    use SyncsVendorList;

    /** Installation-wide data, the same for every team. */
    private const array SHARED = ['tcfSettings.vendors', 'tcfSettings.atps'];

    #[Test]
    public function an_admin_of_another_team_reaches_nothing_and_changes_nothing(): void
    {
        $this->syncVendorList();
        $teamB = Team::factory()->create();
        $project = $this->projectFor(ClientRights::Edit, $teamB);
        $service = Service::factory()->create(['project_id' => $project->id]);
        $setting = new TcfSetting(['project_id' => $project->id, 'enabled' => false, 'vendors' => [755], 'publisher_country_code' => 'DE']);
        $setting->team_id = $teamB->id;
        $setting->save();

        $this->createAndActAs(role: 'admin');

        $queries = ['tcfSettings.show' => ['projectId' => $project->id], 'tcfSettings.suggestions' => ['projectId' => $project->id]];
        $mutations = [
            'tcfSettings.update' => ['projectId' => $project->id, 'version' => 1, 'enabled' => true, 'vendors' => [8], 'publisherCountryCode' => 'AT', 'services' => [['id' => $service->id, 'tcfVendor' => 8]]],
        ];

        $catalog = app(Catalog::class);
        $ours = array_values(array_filter(
            [...array_keys($catalog->queries()), ...array_keys($catalog->mutations())],
            fn (string $name): bool => str_starts_with($name, 'tcfSettings.'),
        ));
        $this->assertEqualsCanonicalizing($ours, [...array_keys($queries), ...array_keys($mutations), ...self::SHARED], 'every operation has a cross-team case');

        foreach ($queries as $name => $args) {
            $this->postJson('/rq/subscribe', ['query' => $name, 'args' => $args])->assertNotFound();
        }
        foreach ($mutations as $name => $args) {
            $this->mutate($name, $args)->assertNotFound();
        }

        $theirs = TcfSetting::query()->withoutTeamScope()->sole();
        $this->assertSame([false, [755], 'DE', 1], [$theirs->enabled, $theirs->vendors, $theirs->publisher_country_code, $theirs->version]);
        $this->assertNull(Service::query()->withoutTeamScope()->find($service->id)?->tcf_vendor);
    }
}
