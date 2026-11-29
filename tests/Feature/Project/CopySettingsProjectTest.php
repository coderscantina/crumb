<?php

declare(strict_types=1);

namespace Tests\Feature\Project;

use App\Actions\Projects\CopyProjectSettings;
use App\Enums\ClientRights;
use App\Models\Category;
use App\Models\Project;
use App\Models\Service;
use App\Models\TcfSetting;
use App\Models\Team;
use App\Mutations\Project\CopySettingsProject;
use App\Mutations\Project\CreateProject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(CopySettingsProject::class)]
#[CoversClass(CreateProject::class)]
#[CoversClass(CopyProjectSettings::class)]
final class CopySettingsProjectTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakePublishing();
        $this->createAndActAs(role: 'member');
    }

    #[Test]
    public function a_new_project_starts_from_every_section_of_another_but_its_links_and_identity(): void
    {
        $source = $this->configuredSource();

        $id = $this->mutate('projects.create', ['clientId' => $source->client_id, 'name' => 'Second shop', 'domains' => ['two.example.com'], 'defaultLocale' => 'de', 'sourceId' => $source->id])
            ->assertOk()
            ->assertJsonPath('result.name', 'Second shop')
            ->assertJsonPath('result.domains', ['two.example.com'])
            ->assertJsonPath('result.locales', ['en', 'fr'])
            ->assertJsonPath('result.defaultLocale', 'fr')
            ->assertJsonPath('result.policyDefault', 'opt-out')
            ->assertJsonPath('result.reaskAfterRejectDays', 30)
            ->assertJsonPath('result.consentLifetimeDays', 180)
            ->assertJsonPath('result.layout', 'bar')
            ->assertJsonPath('result.texts', ['en' => ['banner.title' => 'Cookies, ours'], 'fr' => ['banner.title' => 'Nos cookies']])
            ->assertJsonPath('result.privacyPolicyUrl', null)
            ->assertJsonPath('result.liveVersion', null)
            ->json('result.id');

        $copy = Project::query()->findOrFail($id);
        $this->assertNotSame($source->key, $copy->key);
        $this->assertSame([null, false], [$copy->cookie_domain, $copy->link_handoff]);
        $this->assertSame([...Category::FIXED, 'social'], $copy->categories()->pluck('key')->all());
        $this->assertSame('Social', $copy->categories()->where('key', 'social')->value('name'));
        $this->assertSame([1234], $copy->tcfSetting()->firstOrFail()->vendors);
        $this->assertSame(0, $copy->publications()->count());

        $service = $copy->services()->with('category')->sole();
        $original = $source->services()->sole();
        $this->assertSame([$original->key, 'social'], [$service->key, $service->category->key]);
        $this->assertNotSame($original->id, $service->id);
        $this->assertSame($original->cookies, $service->cookies);

        $linked = $this->mutate('projects.create', ['clientId' => $source->client_id, 'name' => 'Third', 'domains' => [], 'defaultLocale' => 'de', 'sourceId' => $source->id, 'copyLinks' => true]);
        $linked->assertOk()->assertJsonPath('result.privacyPolicyUrl', 'https://source.example/privacy');
    }

    #[Test]
    public function copying_into_a_project_replaces_only_the_chosen_sections(): void
    {
        $source = $this->configuredSource();
        $target = Project::factory()->create(['texts' => ['en' => ['banner.title' => 'Mine']], 'privacy_policy_url' => 'https://target.example/privacy']);
        Category::factory()->create(['project_id' => $target->id, 'key' => 'video', 'name' => 'Video']);
        $kept = Service::factory()->create(['project_id' => $target->id, 'key' => 'gone']);
        $marketing = $target->categories()->where('key', 'marketing')->value('id');

        $this->mutate('projects.copySettings', ['id' => $target->id, 'sourceId' => $source->id, 'sections' => ['services', 'theme']])
            ->assertOk()
            ->assertJsonPath('result.layout', 'bar')
            ->assertJsonPath('result.texts', ['en' => ['banner.title' => 'Mine']])
            ->assertJsonPath('result.policyDefault', 'opt-in')
            ->assertJsonPath('result.privacyPolicyUrl', 'https://target.example/privacy')
            ->assertJsonPath('result.name', $target->name);

        $this->assertNull(Service::query()->find($kept->id));
        $this->assertSame([$source->services()->sole()->key], $target->services()->pluck('key')->all());
        $this->assertSame([...Category::FIXED, 'social'], $target->categories()->pluck('key')->all());
        $this->assertSame($marketing, $target->categories()->where('key', 'marketing')->value('id'), 'categories map by key');
        $this->assertNull($target->tcfSetting()->first());
        $this->assertSame(0, $target->publications()->count());

        $this->mutate('projects.copySettings', ['id' => $target->id, 'sourceId' => $source->id, 'sections' => ['texts', 'links', 'tcf']])->assertOk()
            ->assertJsonPath('result.texts.fr', ['banner.title' => 'Nos cookies'])
            ->assertJsonPath('result.privacyPolicyUrl', 'https://source.example/privacy');
        $this->assertSame([1234], $target->tcfSetting()->firstOrFail()->vendors);

        $this->mutate('projects.copySettings', ['id' => $target->id, 'sourceId' => $target->id, 'sections' => ['theme']])->assertUnprocessable();
        $this->mutate('projects.copySettings', ['id' => $target->id, 'sourceId' => $source->id, 'sections' => ['name']])->assertUnprocessable();
    }

    #[Test]
    public function only_the_agency_copies_and_only_within_the_current_team(): void
    {
        $source = $this->configuredSource();
        $target = Project::factory()->create();
        $theirs = $this->projectFor(ClientRights::Edit, Team::factory()->create());

        $this->mutate('projects.copySettings', ['id' => $target->id, 'sourceId' => $theirs->id, 'sections' => ['services']])->assertNotFound();
        $this->mutate('projects.create', ['clientId' => $target->client_id, 'name' => 'x', 'domains' => [], 'defaultLocale' => 'en', 'sourceId' => $theirs->id])->assertNotFound();
        $this->assertSame(0, $target->services()->count());

        // A client's person, even with the edit right on both projects, never copies.
        $mine = $this->projectFor(ClientRights::Edit);
        $other = Project::factory()->create(['client_id' => $mine->client_id]);
        $this->actingAs($this->clientPerson($mine->client));
        $this->mutate('projects.copySettings', ['id' => $mine->id, 'sourceId' => $other->id, 'sections' => ['theme']])->assertForbidden();
        $this->mutate('projects.copySettings', ['id' => $mine->id, 'sourceId' => $source->id, 'sections' => ['theme']])->assertForbidden();
    }

    /** A project with something in every section, a custom category and a service in it. */
    private function configuredSource(): Project
    {
        $source = Project::factory()->create([
            'locales' => ['en', 'fr'],
            'default_locale' => 'fr',
            'policy_default' => 'opt-out',
            'reask_after_reject_days' => 30,
            'consent_lifetime_days' => 180,
            'cookie_domain' => 'source.example',
            'link_handoff' => true,
            'theme' => ['layout' => 'bar', 'position' => 'bottom', 'tokens' => ['accent' => '#112233'], 'css' => ''],
            'texts' => ['en' => ['banner.title' => 'Cookies, ours'], 'fr' => ['banner.title' => 'Nos cookies']],
            'privacy_policy_url' => 'https://source.example/privacy',
        ]);
        Category::factory()->create(['project_id' => $source->id, 'key' => 'social', 'name' => 'Social', 'position' => 4]);
        Service::factory()->in('social')->create(['project_id' => $source->id]);
        $tcf = new TcfSetting(['project_id' => $source->id, 'enabled' => true, 'vendors' => [1234]]);
        $tcf->team_id = $source->team_id;
        $tcf->save();

        return $source;
    }
}
