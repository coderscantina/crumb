<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Http\Controllers\Auth\PasskeyController;
use App\Http\Controllers\Auth\PasskeyLoginController;
use App\Models\Passkey;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\Auth\PasskeyChallenge;
use App\Services\Auth\TwoFactorAuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\VirtualAuthenticator;
use Tests\TestCase;

#[CoversClass(PasskeyController::class)]
#[CoversClass(PasskeyLoginController::class)]
#[CoversClass(PasskeyChallenge::class)]
final class PasskeyTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function adding_a_passkey_needs_a_password_confirmation_and_asks_for_a_discoverable_verified_credential(): void
    {
        $user = $this->createAndActAs(role: 'member');

        $this->postJson('/auth/passkeys/options')
            ->assertStatus(423)
            ->assertJsonPath('error_code', 'PASSWORD_CONFIRMATION_REQUIRED');

        $this->postJson('/auth/password/confirm', ['password' => 'password'])->assertOk();

        $options = $this->postJson('/auth/passkeys/options')
            ->assertOk()
            ->assertJsonPath('options.rp.id', 'localhost')
            ->assertJsonPath('options.attestation', 'none')
            ->assertJsonPath('options.authenticatorSelection.residentKey', 'required')
            ->assertJsonPath('options.authenticatorSelection.userVerification', 'required')
            ->json('options');

        $authenticator = new VirtualAuthenticator;

        $this->postJson('/auth/passkeys', ['name' => 'Laptop', 'credential' => $authenticator->register($options)])
            ->assertCreated()
            ->assertJsonPath('name', 'Laptop')
            ->assertJsonPath('synced', true);

        $this->getJson('/auth/passkeys')->assertOk()->assertJsonCount(1)->assertJsonPath('0.name', 'Laptop');
        $this->assertTrue($user->securityEvents()->where('event', SecurityEvent::PASSKEY_ADDED)->exists());
    }

    #[Test]
    public function a_credential_from_another_origin_or_relying_party_is_refused(): void
    {
        $this->createAndActAs(role: 'member');
        $this->postJson('/auth/password/confirm', ['password' => 'password'])->assertOk();

        $options = $this->postJson('/auth/passkeys/options')->json('options');
        $this->postJson('/auth/passkeys', ['name' => 'Phish', 'credential' => (new VirtualAuthenticator)->register($options, origin: 'https://evil.test')])
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'PASSKEY_INVALID');

        $options = $this->postJson('/auth/passkeys/options')->json('options');
        $this->postJson('/auth/passkeys', ['name' => 'Phish', 'credential' => (new VirtualAuthenticator)->register($options, rpId: 'evil.test')])
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'PASSKEY_INVALID');

        $this->assertSame(0, Passkey::query()->count());
    }

    #[Test]
    public function a_passkey_signs_in_without_an_email_and_skips_the_totp_challenge(): void
    {
        $user = User::factory()->create([
            'two_factor_secret' => app(TwoFactorAuthService::class)->generateSecret(),
            'two_factor_confirmed_at' => now(),
        ]);
        $authenticator = $this->registerPasskey($user);

        $options = $this->postJson('/auth/passkeys/login/options')
            ->assertOk()
            ->assertJsonPath('options.userVerification', 'required')
            ->assertJsonPath('options.allowCredentials', [])
            ->json('options');

        $this->postJson('/auth/passkeys/login', ['credential' => $authenticator->assert($options)])->assertOk();

        $this->assertAuthenticatedAs($user);
        $this->getJson('/auth/me')->assertOk()->assertJsonPath('user.email', $user->email);
        $this->assertNotNull($user->passkeys()->sole()->last_used_at);
        $this->assertSame(
            ['method' => 'passkey'],
            $user->securityEvents()->where('event', SecurityEvent::SIGNED_IN)->sole()->context,
        );
    }

    #[Test]
    public function a_challenge_works_once_and_not_after_it_expired(): void
    {
        $user = User::factory()->create();
        $authenticator = $this->registerPasskey($user);

        $options = $this->postJson('/auth/passkeys/login/options')->json('options');
        $credential = $authenticator->assert($options);

        $this->postJson('/auth/passkeys/login', ['credential' => $credential])->assertOk();
        $this->post('/auth/logout')->assertNoContent();

        $this->postJson('/auth/passkeys/login', ['credential' => $credential])
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'PASSKEY_EXPIRED');

        $options = $this->postJson('/auth/passkeys/login/options')->json('options');
        $this->travel(6)->minutes();

        $this->postJson('/auth/passkeys/login', ['credential' => $authenticator->assert($options)])
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'PASSKEY_EXPIRED');
        $this->assertGuest();
    }

    #[Test]
    public function an_assertion_without_user_verification_or_from_an_unknown_key_is_refused(): void
    {
        $user = User::factory()->create();
        $authenticator = $this->registerPasskey($user);

        $options = $this->postJson('/auth/passkeys/login/options')->json('options');
        $this->postJson('/auth/passkeys/login', ['credential' => $authenticator->assert($options, userVerified: false)])
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'PASSKEY_FAILED');

        $options = $this->postJson('/auth/passkeys/login/options')->json('options');
        $this->postJson('/auth/passkeys/login', ['credential' => (new VirtualAuthenticator)->assert($options)])
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'PASSKEY_FAILED');

        $this->assertGuest();
    }

    #[Test]
    public function an_unverified_address_is_told_to_verify_and_not_signed_in(): void
    {
        $user = User::factory()->unverified()->create();
        $authenticator = $this->registerPasskey($user);

        $options = $this->postJson('/auth/passkeys/login/options')->json('options');

        $this->postJson('/auth/passkeys/login', ['credential' => $authenticator->assert($options)])
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'EMAIL_NOT_VERIFIED');
        $this->assertGuest();
    }

    #[Test]
    public function removing_a_passkey_needs_a_password_confirmation(): void
    {
        $user = User::factory()->create();
        $this->registerPasskey($user);
        $passkey = $user->passkeys()->sole();
        $this->createAndActAs($user);

        $this->deleteJson("/auth/passkeys/{$passkey->id}")
            ->assertStatus(423)
            ->assertJsonPath('error_code', 'PASSWORD_CONFIRMATION_REQUIRED');

        $this->patchJson("/auth/passkeys/{$passkey->id}", ['name' => 'Work laptop'])->assertOk()->assertJsonPath('name', 'Work laptop');

        $this->postJson('/auth/password/confirm', ['password' => 'password'])->assertOk();
        $this->deleteJson("/auth/passkeys/{$passkey->id}")->assertNoContent();

        $this->assertSame(0, $user->passkeys()->count());
        $this->assertTrue($user->securityEvents()->where('event', SecurityEvent::PASSKEY_REMOVED)->exists());
    }

    #[Test]
    public function another_account_cannot_rename_remove_or_register_a_passkey_it_does_not_own(): void
    {
        $owner = User::factory()->create();
        $authenticator = $this->registerPasskey($owner);
        $passkey = $owner->passkeys()->sole();

        $this->createAndActAs(User::factory()->create());
        $this->postJson('/auth/password/confirm', ['password' => 'password'])->assertOk();

        $this->patchJson("/auth/passkeys/{$passkey->id}", ['name' => 'Mine now'])->assertNotFound();
        $this->deleteJson("/auth/passkeys/{$passkey->id}")->assertNotFound();
        $this->getJson('/auth/passkeys')->assertOk()->assertJsonCount(0);

        // The same credential id offered to a second account.
        $options = $this->postJson('/auth/passkeys/options')->json('options');
        $this->postJson('/auth/passkeys', ['name' => 'Copy', 'credential' => $authenticator->register($options)])
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'PASSKEY_INVALID');

        $this->assertSame('Laptop', $passkey->refresh()->name);
        $this->assertSame(1, Passkey::query()->count());
    }

    /** Registers a passkey through the real endpoints, then leaves the test signed out. */
    private function registerPasskey(User $user): VirtualAuthenticator
    {
        $this->createAndActAs($user);
        $this->postJson('/auth/password/confirm', ['password' => 'password'])->assertOk();

        $authenticator = new VirtualAuthenticator;
        $options = $this->postJson('/auth/passkeys/options')->json('options');
        $this->postJson('/auth/passkeys', ['name' => 'Laptop', 'credential' => $authenticator->register($options)])->assertCreated();

        $this->app['auth']->forgetGuards();
        $this->flushSession();

        return $authenticator;
    }
}
