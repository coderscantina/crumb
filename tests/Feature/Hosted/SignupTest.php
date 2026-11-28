<?php

declare(strict_types=1);

namespace Tests\Feature\Hosted;

use App\Actions\Hosted\CompleteSignup;
use App\Actions\Hosted\InviteSignup;
use App\Actions\Hosted\JoinWaitlist;
use App\Console\Commands\HostedInviteCommand;
use App\Http\Controllers\Hosted\SignupController;
use App\Models\Signup;
use App\Models\Team;
use App\Models\User;
use App\Notifications\SignupInviteNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Hosted crumb's way in (decision 0013): the waitlist, the operator's invite
 * and the signup that creates a team whose owner is the invited person.
 */
#[CoversClass(SignupController::class)]
#[CoversClass(JoinWaitlist::class)]
#[CoversClass(InviteSignup::class)]
#[CoversClass(CompleteSignup::class)]
#[CoversClass(HostedInviteCommand::class)]
final class SignupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['crumb.hosted.enabled' => true]);
        $this->seedRoles();
    }

    /**
     * @return array{Signup, string}
     */
    private function invited(string $email = 'ada@agency.test'): array
    {
        Notification::fake();
        $this->artisan('hosted:invite', ['email' => $email])->assertSuccessful();

        $token = '';
        Notification::assertSentTo(new AnonymousNotifiable, SignupInviteNotification::class, function (SignupInviteNotification $notification, array $channels, AnonymousNotifiable $notifiable) use (&$token, $email): bool {
            $url = (string) $notification->toMail($notifiable)->actionUrl;
            $token = substr($url, strrpos($url, 'token=') + 6);

            return $notifiable->routes['mail'] === $email;
        });

        return [Signup::query()->where('email', $email)->sole(), $token];
    }

    #[Test]
    public function joining_the_waitlist_answers_the_same_for_a_known_address_and_keeps_the_first_entry(): void
    {
        $entry = ['email' => 'Ada@Agency.test', 'name' => 'Ada', 'agency' => 'Lovelace Digital', 'note' => '40 client sites'];

        $this->postJson('/auth/waitlist', $entry)->assertStatus(202);
        $this->postJson('/auth/waitlist', [...$entry, 'name' => 'Someone else'])->assertStatus(202);

        $signup = Signup::query()->sole();
        $this->assertSame(['ada@agency.test', 'Ada', 'Lovelace Digital', null], [$signup->email, $signup->name, $signup->agency, $signup->invited_at]);
        $this->postJson('/auth/waitlist', ['email' => 'not-an-address', 'name' => 'x', 'agency' => 'y'])->assertUnprocessable();
    }

    #[Test]
    public function an_invited_address_creates_its_own_team_and_becomes_its_owner(): void
    {
        $this->postJson('/auth/waitlist', ['email' => 'ada@agency.test', 'name' => 'Ada', 'agency' => 'Lovelace Digital'])->assertStatus(202);
        [$signup, $token] = $this->invited();

        $this->getJson("/auth/signups/{$signup->id}?token={$token}")
            ->assertOk()
            ->assertJsonPath('email', 'ada@agency.test')
            ->assertJsonPath('agency', 'Lovelace Digital')
            ->assertJsonPath('accountExists', false);

        $this->postJson("/auth/signups/{$signup->id}", ['token' => $token, 'name' => 'Ada Lovelace', 'agency' => 'Lovelace Digital GmbH', 'password' => 'a-long-passphrase', 'password_confirmation' => 'a-long-passphrase'])
            ->assertCreated()
            ->assertJsonPath('user.email', 'ada@agency.test');

        $user = User::query()->where('email', 'ada@agency.test')->sole();
        $team = Team::query()->where('name', 'Lovelace Digital GmbH')->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame($team->id, $user->current_team_id);
        $this->assertRole($user, 'owner', $team);
        $this->assertSame($team->id, $signup->fresh()?->team_id);
    }

    #[Test]
    public function a_signup_link_works_once_with_its_own_token_and_until_it_expires(): void
    {
        [$signup, $token] = $this->invited();
        $register = ['token' => $token, 'name' => 'Ada', 'agency' => 'Lovelace', 'password' => 'a-long-passphrase', 'password_confirmation' => 'a-long-passphrase'];

        $this->getJson("/auth/signups/{$signup->id}?token=".str_repeat('x', 48))->assertNotFound();
        $this->postJson("/auth/signups/{$signup->id}", [...$register, 'token' => str_repeat('x', 48)])->assertForbidden();

        $this->travel(15)->days();
        $this->getJson("/auth/signups/{$signup->id}?token={$token}")->assertNotFound();
        $this->postJson("/auth/signups/{$signup->id}", $register)->assertForbidden();
        $this->travelBack();

        $this->postJson("/auth/signups/{$signup->id}", $register)->assertCreated();
        $this->app['auth']->guard('web')->logout();
        $this->flushSession();
        $this->postJson("/auth/signups/{$signup->id}", $register)->assertForbidden();
        $this->assertSame(1, Team::query()->count());
        $this->artisan('hosted:invite', ['email' => 'ada@agency.test'])->assertFailed();
    }

    #[Test]
    public function an_existing_account_signs_in_first_and_then_gets_the_new_team_as_well(): void
    {
        $this->createAndActAs(User::factory()->create(['email' => 'ada@agency.test']), 'member');
        $first = $this->team();
        $this->app['auth']->forgetGuards();
        [$signup, $token] = $this->invited();

        $this->getJson("/auth/signups/{$signup->id}?token={$token}")->assertJsonPath('accountExists', true);
        $this->postJson("/auth/signups/{$signup->id}", ['token' => $token, 'name' => 'Imposter', 'agency' => 'Theirs', 'password' => 'a-long-passphrase', 'password_confirmation' => 'a-long-passphrase'])->assertForbidden();

        $other = User::factory()->create();
        $this->actingAs($other)->postJson("/auth/signups/{$signup->id}", ['token' => $token, 'agency' => 'Theirs'])->assertForbidden();

        $user = User::query()->where('email', 'ada@agency.test')->sole();
        $this->actingAs($user)->postJson("/auth/signups/{$signup->id}", ['token' => $token, 'agency' => 'Lovelace'])->assertCreated();

        $this->assertRole($user, 'member', $first);
        $this->assertRole($user, 'owner', Team::query()->where('name', 'Lovelace')->sole());
    }

    #[Test]
    public function hosted_turns_open_registration_off_and_self_hosting_has_no_waitlist(): void
    {
        $this->postJson('/auth/register', ['name' => 'Eve', 'email' => 'eve@example.test', 'password' => 'a-long-passphrase', 'password_confirmation' => 'a-long-passphrase'])
            ->assertForbidden()
            ->assertJsonPath('error_code', 'REGISTRATION_CLOSED');

        config(['crumb.hosted.enabled' => false]);
        $this->postJson('/auth/waitlist', ['email' => 'ada@agency.test', 'name' => 'Ada', 'agency' => 'Lovelace'])->assertNotFound();
        $this->artisan('hosted:invite', ['email' => 'ada@agency.test'])->assertFailed();
        $this->assertSame(0, Signup::query()->count());
    }
}
