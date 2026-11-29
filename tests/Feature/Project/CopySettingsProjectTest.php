<?php

declare(strict_types=1);

namespace Tests\Feature\Project;

use App\Actions\Projects\CopyProjectSettings;
use App\Enums\ClientRights;
use App\Enums\GoogleConsentMode;
use App\Enums\ProjectCopyGroup;
use App\Models\Category;
use App\Models\Client;
use App\Models\ManagedScript;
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
    public function copying_into_a_project_replaces_only_the_chosen_groups(): void
    {
        $source = $this->source();
        $target = Project::factory()->create(['texts' => ['en' => ['banner.title' => 'Mine']], 'policy_default' => 'opt-in']);
        Category::factory()->create(['project_id' => $target->id, 'key' => 'video']);
        $gone = Service::factory()->create(['project_id' => $target->id, 'key' => 'gone']);
        $script = ManagedScript::factory()->create(['service_id' => Service::factory()->create(['project_id' => $target->id, 'key' => 'ga'])->id]);
        $marketing = $target->categories()->where('key', 'marketing')->value('id');

        $this->mutate('projects.copySettings', ['id' => $target->id, 'sourceId' => $source->id, 'groups' => ['services', 'theme']])
            ->assertOk()
            ->assertJsonPath('result.layout', 'bar')
            ->assertJsonPath('result.texts', ['en' => ['banner.title' => 'Mine']])
            ->assertJsonPath('result.policyDefault', 'opt-in')
            ->assertJsonPath('result.name', $target->name)
            ->assertJsonPath('result.liveVersion', null);

        $this->assertNull(Service::query()->find($gone->id));
        $this->assertSame(['ga', 'matomo'], $target->services()->orderBy('key')->pluck('key')->all(), 'the scripted service stays');
        $this->assertNotNull(ManagedScript::query()->find($script->id));
        $this->assertSame([...Category::FIXED, 'social'], $target->categories()->orderBy('position')->pluck('key')->all());
        $this->assertSame($marketing, $target->categories()->where('key', 'marketing')->value('id'), 'categories map by key');

        $this->mutate('projects.copySettings', ['id' => $target->id, 'sourceId' => $target->id, 'groups' => ['theme']])->assertUnprocessable();
        $this->mutate('projects.copySettings', ['id' => $target->id, 'sourceId' => $source->id, 'groups' => ['identity']])->assertUnprocessable();
    }

    #[Test]
    public function a_project_of_another_client_in_the_team_is_a_source(): void
    {
        $source = $this->source();
        $client = Client::factory()->create();
        $target = Project::factory()->create(['client_id' => $client->id]);

        $this->mutate('projects.create', ['clientId' => $client->id, 'name' => 'Second', 'domains' => [], 'defaultLocale' => 'de', 'copyFrom' => $source->id, 'copy' => ['theme']])
            ->assertOk()
            ->assertJsonPath('result.layout', 'bar');
        $this->mutate('projects.copySettings', ['id' => $target->id, 'sourceId' => $source->id, 'groups' => ['policy']])
            ->assertOk()
            ->assertJsonPath('result.policyDefault', 'opt-out');
    }

    #[Test]
    public function another_teams_project_is_never_a_source(): void
    {
        $target = Project::factory()->create();
        $theirs = $this->projectFor(ClientRights::Edit, Team::factory()->create());

        $this->mutate('projects.copySettings', ['id' => $target->id, 'sourceId' => $theirs->id, 'groups' => ['theme']])->assertNotFound();
        $this->mutate('projects.create', ['clientId' => $target->client_id, 'name' => 'x', 'domains' => [], 'defaultLocale' => 'en', 'copyFrom' => $theirs->id, 'copy' => ['theme']])->assertNotFound();
    }

    #[Test]
    public function a_clients_person_never_copies_even_with_the_edit_right(): void
    {
        $mine = $this->projectFor(ClientRights::Edit);
        $other = Project::factory()->create(['client_id' => $mine->client_id, 'theme' => ['layout' => 'bar', 'position' => 'bottom', 'tokens' => [], 'css' => '']]);
        $this->actingAs($this->clientPerson($mine->client));

        $this->mutate('projects.copySettings', ['id' => $mine->id, 'sourceId' => $other->id, 'groups' => ['theme']])->assertForbidden();
        $this->assertNotSame('bar', $mine->fresh()?->theme['layout']);
    }

    #[Test]
    public function the_cookie_domain_and_the_identity_are_never_copied(): void
    {
        $source = $this->source();
        $target = Project::factory()->create(['cookie_domain' => 'target.example', 'domains' => ['www.target.example']]);
        $all = array_column(ProjectCopyGroup::cases(), 'value');

        $this->mutate('projects.copySettings', ['id' => $target->id, 'sourceId' => $source->id, 'groups' => $all])->assertOk();
        $copy = $this->mutate('projects.create', ['clientId' => $source->client_id, 'name' => 'Third', 'domains' => [], 'defaultLocale' => 'de', 'copyFrom' => $source->id, 'copy' => $all])
            ->assertOk()
            ->json('result.id');

        $target->refresh();
        $this->assertSame(['target.example', ['www.target.example']], [$target->cookie_domain, $target->domains]);
        $this->assertNotSame($source->name, $target->name);
        $this->assertNull(Project::query()->findOrFail($copy)->cookie_domain);
    }

    #[Test]
    public function links_languages_tcf_and_the_newer_policy_fields_copy_with_their_groups(): void
    {
        $source = $this->source();
        TcfSetting::query()->create(['project_id' => $source->id, 'enabled' => true, 'vendors' => [755], 'publisher_country_code' => 'AT', 'atps' => [89], 'require_consent_purposes' => [2], 'resurface_link' => true]);
        $target = Project::factory()->create(['privacy_policy_url' => 'https://target.example/privacy']);

        $this->mutate('projects.copySettings', ['id' => $target->id, 'sourceId' => $source->id, 'groups' => ['theme']])->assertOk();
        $this->assertSame('https://target.example/privacy', $target->fresh()?->privacy_policy_url, 'links only with their group');

        $this->mutate('projects.copySettings', ['id' => $target->id, 'sourceId' => $source->id, 'groups' => ['links', 'locales', 'tcf', 'policy']])->assertOk();

        $target->refresh();
        $this->assertSame(
            ['https://source.example/privacy', 'https://source.example/imprint', ['de', 'en'], 'en', 90, GoogleConsentMode::Advanced],
            [$target->privacy_policy_url, $target->imprint_url, $target->locales, $target->default_locale, $target->reask_after_accept_days, $target->consent_mode],
        );
        $tcf = TcfSetting::query()->where('project_id', $target->id)->firstOrFail();
        $this->assertSame([true, [755], 'AT', [89], [2]], [$tcf->enabled, $tcf->vendors, $tcf->publisher_country_code, $tcf->atps, $tcf->require_consent_purposes]);
        $this->assertFalse($tcf->resurface_link, 'the target confirms its own pages');

        $this->mutate('projects.copySettings', ['id' => $target->id, 'sourceId' => Project::factory()->create()->id, 'groups' => ['tcf']])->assertOk();
        $this->assertFalse(TcfSetting::query()->where('project_id', $target->id)->exists(), 'a source without TCF settings removes them');
    }

    /** A project with a look, a policy, links, two languages, texts, a custom category and a service in it. */
    private function source(): Project
    {
        $source = Project::factory()->create([
            'policy_default' => 'opt-out',
            'cookie_domain' => 'source.example',
            'privacy_policy_url' => 'https://source.example/privacy',
            'imprint_url' => 'https://source.example/imprint',
            'locales' => ['de', 'en'],
            'default_locale' => 'en',
            'reask_after_accept_days' => 90,
            'consent_mode' => 'advanced',
            'theme' => ['layout' => 'bar', 'position' => 'bottom', 'tokens' => [], 'css' => ''],
            'texts' => ['en' => ['banner.title' => 'Cookies, ours']],
        ]);
        Category::factory()->create(['project_id' => $source->id, 'key' => 'social', 'position' => 4]);
        Service::factory()->in('social')->create(['project_id' => $source->id, 'key' => 'matomo']);

        return $source;
    }
}
