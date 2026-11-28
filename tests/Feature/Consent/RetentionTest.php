<?php

declare(strict_types=1);

namespace Tests\Feature\Consent;

use App\Models\ConsentSetting;
use App\Mutations\ConsentSetting\UpdateConsentSetting;
use App\Queries\ConsentSetting\ShowConsentSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(ShowConsentSetting::class)]
#[CoversClass(UpdateConsentSetting::class)]
final class RetentionTest extends TestCase
{
    use InteractsWithReactive;
    use RefreshDatabase;

    #[Test]
    public function a_team_keeps_records_three_years_until_an_owner_or_admin_changes_it(): void
    {
        $owner = $this->createAndActAs(role: 'owner');

        $this->postJson('/rq/subscribe', ['query' => 'consentSettings.show'])
            ->assertOk()
            ->assertJsonPath('result', ['defaultMonths' => 36, 'maxMonths' => 120, 'retentionMonths' => 36]);

        $this->mutate('consentSettings.update', ['retentionMonths' => 12])->assertOk()->assertJsonPath('result.retentionMonths', 12);
        $this->mutate('consentSettings.update', ['retentionMonths' => 24])->assertOk();

        $this->assertSame(1, ConsentSetting::query()->count());
        $this->assertSame(24, ConsentSetting::retentionMonths((string) $owner->current_team_id));
        $this->postJson('/rq/subscribe', ['query' => 'consentSettings.show'])->assertOk()->assertJsonPath('result.retentionMonths', 24);
    }

    #[Test]
    public function a_member_reads_the_retention_but_cannot_change_it(): void
    {
        $this->createAndActAs(role: 'member');

        $this->postJson('/rq/subscribe', ['query' => 'consentSettings.show'])->assertOk();
        $this->mutate('consentSettings.update', ['retentionMonths' => 1])->assertForbidden();

        $this->assertSame(0, ConsentSetting::query()->count());
    }

    #[Test]
    public function the_retention_stays_between_one_and_a_hundred_twenty_months(): void
    {
        $this->createAndActAs(role: 'admin');

        $this->mutate('consentSettings.update', ['retentionMonths' => 0])->assertUnprocessable();
        $this->mutate('consentSettings.update', ['retentionMonths' => 121])->assertUnprocessable();
        $this->mutate('consentSettings.update', ['retentionMonths' => 120])->assertOk();
    }
}
