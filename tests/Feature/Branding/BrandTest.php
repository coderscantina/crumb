<?php

declare(strict_types=1);

namespace Tests\Feature\Branding;

use App\Actions\Invites\CreateInvite;
use App\Listeners\BrandNotification;
use App\Models\Branding;
use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Notifications\ApprovalRequestedNotification;
use App\Support\Brand;
use App\Support\CurrentTeam;
use App\Support\RuntimeConfigPayload;
use App\Support\Theme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mime\Email;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(Brand::class)]
#[CoversClass(BrandNotification::class)]
final class BrandTest extends TestCase
{
    use PublishesProjects;
    use RefreshDatabase;

    #[Test]
    public function a_client_person_sees_the_agency_brand_in_the_shell(): void
    {
        app(CurrentTeam::class)->run($this->team(), fn () => Branding::query()->create([
            'name' => 'Acme Agency',
            'accent' => '#1d4ed8',
            'support_email' => 'help@acme.test',
        ]));
        $client = Client::factory()->create(['team_id' => $this->team()->id]);
        $this->actingAs($this->clientPerson($client));

        $this->getJson('/auth/me')
            ->assertOk()
            ->assertJsonPath('brand.name', 'Acme Agency')
            ->assertJsonPath('brand.accent', '#1d4ed8')
            ->assertJsonPath('brand.accentForeground', '#ffffff')
            ->assertJsonPath('brand.supportEmail', 'help@acme.test')
            ->assertJsonPath('brand.whiteLabel', true);
    }

    #[Test]
    public function a_dark_accent_gets_a_lighter_variant_for_dark_mode(): void
    {
        config(['crumb.brand.accent' => '#1d4ed8']);
        $brand = Brand::install();

        // Blue-700 reaches only 2.4:1 on the dark canvas, so dark mode gets a lighter blue that stands out and still carries text.
        $this->assertSame('#1d4ed8', $brand->accent);
        $this->assertNotSame('#1d4ed8', $brand->accentDark);
        $this->assertGreaterThanOrEqual(3.0, Theme::contrast((string) $brand->accentDark, '#131316'));
        $this->assertNotNull($brand->accentDarkForeground);
    }

    #[Test]
    public function the_install_brand_comes_from_the_environment_and_fills_what_a_team_leaves_out(): void
    {
        config([
            'crumb.brand.name' => 'Northwind',
            'crumb.brand.logo_url' => 'https://northwind.test/logo.png',
            'crumb.brand.accent' => '#777777',
        ]);

        $install = RuntimeConfigPayload::build()->brand;
        $this->assertSame('Northwind', $install->name);
        $this->assertSame('https://northwind.test/logo.png', $install->logoUrl);
        // Unreadable text on it: the default accent stays.
        $this->assertNull($install->accent);

        $this->createAndActAs(role: 'member');
        $this->getJson('/auth/me')->assertOk()->assertJsonPath('brand.name', 'Northwind');
    }

    #[Test]
    public function an_invite_mail_wears_the_team_brand(): void
    {
        app(CurrentTeam::class)->run($this->team(), fn () => Branding::query()->create([
            'name' => 'Acme Agency',
            'support_url' => 'https://acme.test/help',
        ]));
        $this->seedRoles();
        $admin = User::factory()->create();
        $this->assignRole($admin, 'admin');

        app(CurrentTeam::class)->run($this->team(), fn () => app(CreateInvite::class)->execute('guest@example.test', Role::byKey('member'), $admin));

        $transport = Mail::mailer()->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $mail = $transport->messages()->first()?->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $mail);
        $this->assertStringContainsString('Acme Agency', (string) $mail->getSubject());
        $this->assertStringContainsString('https://acme.test/help', (string) $mail->getHtmlBody());
        $this->assertStringNotContainsString('crumb', strtolower((string) $mail->getHtmlBody()));
    }

    #[Test]
    public function a_mail_to_a_client_person_wears_the_agency_brand(): void
    {
        app(CurrentTeam::class)->run($this->team(), fn () => Branding::query()->create([
            'name' => 'Acme Agency',
            'support_email' => 'help@acme.test',
        ]));
        $client = Client::factory()->create(['team_id' => $this->team()->id]);

        $this->clientPerson($client)->notify(new ApprovalRequestedNotification('project-1', 'Shop', 2, 'Ada'));

        $transport = Mail::mailer()->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $mail = $transport->messages()->first()?->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $mail);
        $this->assertStringContainsString('Acme Agency', (string) $mail->getHtmlBody());
        $this->assertStringContainsString('help@acme.test', (string) $mail->getHtmlBody());
        $this->assertStringNotContainsString('crumb', strtolower((string) $mail->getHtmlBody()));
    }
}
