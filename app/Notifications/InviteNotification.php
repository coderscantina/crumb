<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Invite;
use App\Notifications\Contracts\SentForTeam;
use App\Support\MailBrand;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Carries only what the mail needs (never the model): the accept URL with
 * the one-time token, the inviter's display name and the team whose brand
 * the mail wears.
 */
class InviteNotification extends Notification implements SentForTeam
{
    private readonly string $teamId;

    private readonly string $url;

    private readonly ?string $invitedBy;

    private readonly string $expiresAt;

    public function __construct(Invite $invite, string $token)
    {
        $this->teamId = $invite->team_id;
        $this->url = url("/invites/{$invite->id}?token={$token}");
        $this->invitedBy = $invite->inviter?->name;
        $this->expiresAt = $invite->expires_at->toDayDateTimeString();
    }

    public function brandTeamId(): string
    {
        return $this->teamId;
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $app = MailBrand::name();

        return (new MailMessage)
            ->subject(__('auth.invite_subject', ['app' => $app]))
            ->line($this->invitedBy !== null
                ? __('auth.invite_line_by', ['name' => $this->invitedBy, 'app' => $app])
                : __('auth.invite_line', ['app' => $app]))
            ->action(__('auth.invite_action'), $this->url)
            ->line(__('auth.invite_expires', ['date' => $this->expiresAt]));
    }
}
