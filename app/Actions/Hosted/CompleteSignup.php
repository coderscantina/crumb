<?php

declare(strict_types=1);

namespace App\Actions\Hosted;

use App\Actions\Users\CreateUser;
use App\Models\Role;
use App\Models\Signup;
use App\Models\Team;
use App\Models\User;
use App\Services\Auth\AuthorizationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Turns an invited signup into a team of its own (decision 0013): the
 * account, or the signed-in account with the invited address, becomes the
 * new team's owner and the app opens there. The team cannot work until its
 * owner accepts the DPA (App\Support\Hosted::dpaRequired).
 */
final readonly class CompleteSignup
{
    public function __construct(
        private CreateUser $createUser,
        private AuthorizationService $authorization,
    ) {}

    /**
     * @param  array{name: string, password: string}|null  $registration  null when signed in already
     */
    public function execute(Signup $signup, string $token, string $agency, ?User $existing, ?array $registration): User
    {
        if (! $signup->isOpen() || ! $signup->tokenMatches($token)) {
            throw new AuthorizationException(__('hosted.signup.invalid'));
        }

        return DB::transaction(function () use ($signup, $agency, $existing, $registration): User {
            $locked = Signup::query()->lockForUpdate()->findOrFail($signup->id);

            if (! $locked->isOpen()) {
                throw new AuthorizationException(__('hosted.signup.invalid'));
            }

            if ($existing !== null) {
                if (strcasecmp($existing->email, $locked->email) !== 0) {
                    throw new AuthorizationException(__('hosted.signup.emailMismatch'));
                }
                $user = $existing;
            } elseif ($registration === null || User::query()->where('email', $locked->email)->exists()) {
                throw new AuthorizationException(__('hosted.signup.signInFirst'));
            } else {
                $user = $this->createUser->execute([
                    'name' => $registration['name'],
                    'email' => $locked->email,
                    'password' => $registration['password'],
                    // The invite went to this address, which is verification enough.
                    'email_verified_at' => now(),
                ]);
            }

            $team = Team::query()->create(['name' => $agency]);
            $this->createUser->join($user, $team, Role::byKey(Role::OWNER));
            $this->authorization->invalidateUser($user);

            $locked->agency = $agency;
            $locked->completed_at = now();
            $locked->team_id = $team->id;
            $locked->save();

            return $user;
        });
    }
}
