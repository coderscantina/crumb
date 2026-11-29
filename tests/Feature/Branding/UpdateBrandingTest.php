<?php

declare(strict_types=1);

namespace Tests\Feature\Branding;

use App\Models\Branding;
use App\Models\Client;
use App\Models\Team;
use App\Mutations\Branding\UpdateBranding;
use App\Queries\Branding\ShowBranding;
use App\Support\CurrentTeam;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(UpdateBranding::class)]
#[CoversClass(ShowBranding::class)]
final class UpdateBrandingTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;

    private const array BRANDING = [
        'name' => 'Acme Agency',
        'accent' => '#1D4ED8',
        'supportEmail' => 'help@acme.test',
        'supportUrl' => 'https://acme.test/help',
    ];

    /**
     * @return array<string, array{string}>
     */
    public static function managers(): array
    {
        return ['owner' => ['owner'], 'admin' => ['admin']];
    }

    #[Test]
    #[DataProvider('managers')]
    public function owners_and_admins_set_the_team_branding(string $role): void
    {
        $this->createAndActAs(role: $role);

        $this->mutate('branding.update', self::BRANDING)
            ->assertOk()
            ->assertJsonPath('result.name', 'Acme Agency')
            ->assertJsonPath('result.accent', '#1d4ed8');

        $this->assertDatabaseHas('brandings', [
            'team_id' => $this->team()->id,
            'name' => 'Acme Agency',
            'accent' => '#1d4ed8',
            'support_email' => 'help@acme.test',
        ]);
        $this->postJson('/rq/subscribe', ['query' => 'branding.show'])->assertOk()->assertJsonPath('result.supportUrl', 'https://acme.test/help');
    }

    #[Test]
    public function members_and_client_people_cannot_read_or_change_it(): void
    {
        $this->createAndActAs(role: 'member');
        $this->mutate('branding.update', self::BRANDING)->assertForbidden();
        $this->postJson('/rq/subscribe', ['query' => 'branding.show'])->assertForbidden();

        $client = Client::factory()->create(['team_id' => $this->team()->id]);
        $this->actingAs($this->clientPerson($client));
        $this->mutate('branding.update', self::BRANDING)->assertForbidden();

        $this->assertDatabaseCount('brandings', 0);
    }

    #[Test]
    public function an_accent_that_text_cannot_be_read_on_is_refused(): void
    {
        $this->createAndActAs(role: 'owner');

        $this->mutate('branding.update', [...self::BRANDING, 'accent' => '#777777'])->assertUnprocessable();
        $this->mutate('branding.update', [...self::BRANDING, 'accent' => 'blue'])->assertUnprocessable();

        $this->assertDatabaseCount('brandings', 0);
    }

    #[Test]
    public function it_changes_only_the_current_team(): void
    {
        $other = Team::factory()->create();
        app(CurrentTeam::class)->run($other, fn () => Branding::query()->create(['name' => 'Other agency']));

        $this->createAndActAs(role: 'owner');
        $this->postJson('/rq/subscribe', ['query' => 'branding.show'])->assertOk()->assertJsonPath('result.name', null);
        $this->mutate('branding.update', self::BRANDING)->assertOk();

        $this->assertDatabaseHas('brandings', ['team_id' => $other->id, 'name' => 'Other agency']);
    }
}
