<?php

declare(strict_types=1);

namespace App\Actions\Invites;

use App\Actions\Users\CreateUser;
use App\Models\Invite;
use App\Models\User;
use App\Notifications\InviteAcceptedNotification;
use App\Services\Auth\AuthorizationService;
use App\Support\CurrentTeam;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Accepts an invite either for an existing account with the invited address
 * or by creating one. Either way the account joins the invite's team with the
 * invited role, and the app opens in that team.
 */
class AcceptInvite
{
    public function __construct(
        private readonly CreateUser $createUser,
        private readonly AuthorizationService $authorization,
    ) {}

    /**
     * @param  array{name: string, password: string}|null  $registration
     */
    public function execute(Invite $invite, string $token, ?User $existing, ?array $registration): User
    {
        if (! $invite->isPending() || ! $invite->tokenMatches($token)) {
            throw new AuthorizationException(__('auth.invite_invalid'));
        }

        // The invitee is not in the team yet, so the team scope cannot be the
        // signed-in user's: everything here acts in the invite's team.
        return app(CurrentTeam::class)->run($invite->team_id, fn (): User => DB::transaction(function () use ($invite, $existing, $registration) {
            $locked = Invite::query()->lockForUpdate()->findOrFail($invite->id);

            if (! $locked->isPending()) {
                throw new AuthorizationException(__('auth.invite_invalid'));
            }

            if ($existing !== null) {
                if (strcasecmp($existing->email, $locked->email) !== 0) {
                    throw new AuthorizationException(__('auth.invite_email_mismatch'));
                }

                $user = $existing;
            } else {
                if ($registration === null) {
                    throw new AuthorizationException(__('auth.invite_requires_account'));
                }

                $user = $this->createUser->execute([
                    'name' => $registration['name'],
                    'email' => $locked->email,
                    'password' => $registration['password'],
                    // The invite went to this address, which is verification enough.
                    'email_verified_at' => now(),
                ]);
            }

            // Someone already in the team keeps the role they have.
            $this->createUser->join($user, $locked->team, $locked->role, $locked->client_id);
            $this->authorization->invalidateUser($user);

            $locked->accepted_at = now();
            $locked->save();

            // The person who sent it is the one waiting to hear. Queued, so a
            // dead mail server cannot fail the acceptance itself.
            $locked->inviter?->notify(new InviteAcceptedNotification($user->name, $user->email));

            return $user;
        }));
    }
}
