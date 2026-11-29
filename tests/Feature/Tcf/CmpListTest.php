<?php

declare(strict_types=1);

namespace Tests\Feature\Tcf;

use App\Actions\Publishing\CompileProject;
use App\Actions\Tcf\CompileTcf;
use App\Actions\Tcf\SyncCmpList;
use App\Enums\ClientRights;
use App\Models\Project;
use App\Models\TcfList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\Concerns\SyncsVendorList;
use Tests\TestCase;

#[CoversClass(SyncCmpList::class)]
#[CoversClass(CompileTcf::class)]
final class CmpListTest extends TestCase
{
    use PublishesProjects;
    use RefreshDatabase;
    use SyncsVendorList;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakePublishing();
        $this->createAndActAs(role: 'admin');
        $this->syncVendorList();
        $this->project = $this->projectFor(ClientRights::Edit);
        $this->project->update(['privacy_policy_url' => 'https://example.com/privacy', 'theme' => self::TCF_THEME]);
        $this->project->tcfSetting()->forceCreate(['team_id' => $this->project->team_id, 'enabled' => true, 'vendors' => [755], 'publisher_country_code' => 'AT']);
    }

    /** @return array<int, string> */
    private function problems(): array
    {
        return app(CompileProject::class)->execute($this->project->refresh())->problems;
    }

    #[Test]
    public function the_cmp_list_is_synced_and_asked_for_again_only_after_its_max_age(): void
    {
        $this->artisan('tcf:sync')->expectsOutputToContain('Stored the CMP list with 5 CMPs')->assertSuccessful();
        $this->travel(6)->days();
        $this->artisan('tcf:sync')->expectsOutputToContain('CMP list still fresh')->assertSuccessful();

        $this->assertCount(1, Http::recorded(fn (Request $request): bool => $request->url() === self::CMP_LIST_URL));
        $this->assertSame(['name' => 'LiveRamp', 'deletedDate' => '2024-11-13T14:55:31.549Z'], TcfList::cmps()[3] ?? null);
    }

    #[Test]
    public function the_test_cmp_id_publishes_only_in_local_and_testing(): void
    {
        $this->assertSame([], $this->problems());

        $this->app['env'] = 'production';
        $this->assertSame(['projects.problems.tcfCmpList'], $this->problems(), 'no CMP list yet');

        app(SyncCmpList::class)->execute();
        $this->assertSame(['projects.problems.tcfCmpUnlisted'], $this->problems());
    }

    #[Test]
    public function a_cmp_id_must_be_on_the_list_and_not_deleted(): void
    {
        $this->app['env'] = 'production';
        config(['crumb.tcf.cmp_id' => 4094]);
        TcfList::store(TcfList::CMPS, now(), [4094 => ['name' => 'Test CMP', 'deletedDate' => null]]);
        $this->assertSame([], $this->problems());

        // IAB announces a deletion ahead of time; until then the ID still counts.
        TcfList::store(TcfList::CMPS, now(), [4094 => ['name' => 'Test CMP', 'deletedDate' => now()->addWeek()->toIso8601String()]]);
        $this->assertSame([], $this->problems());

        TcfList::store(TcfList::CMPS, now(), [4094 => ['name' => 'Test CMP', 'deletedDate' => now()->subDay()->toIso8601String()]]);
        $this->assertSame(['projects.problems.tcfCmpDeleted'], $this->problems());
    }
}
