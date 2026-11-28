<?php

declare(strict_types=1);

namespace App\Actions\Hosted;

use App\Models\Signup;
use App\Notifications\SignupInviteNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Invites an address to create a team on hosted crumb: approves its waitlist
 * entry, or invites it directly. Mails a one-time link and keeps only the
 * token's hash; inviting again replaces the token and the expiry.
 */
final class InviteSignup
{
    public function execute(string $email, ?string $agency = null): Signup
    {
        $signup = Signup::query()->firstOrNew(['email' => mb_strtolower($email)]);

        if ($signup->completed_at !== null) {
            throw new InvalidArgumentException("{$signup->email} already has a team.");
        }

        $token = Str::random(48);
        $signup->agency = $agency ?? $signup->agency;
        $signup->token_hash = hash('sha256', $token);
        $signup->invited_at = now();
        $signup->expires_at = now()->addDays((int) config('crumb.hosted.signup_expiry_days'));
        $signup->save();

        Notification::route('mail', $signup->email)->notify(new SignupInviteNotification($signup, $token));

        return $signup;
    }
}
