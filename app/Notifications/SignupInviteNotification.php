<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Signup;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The link that lets an invited address create its team on hosted crumb.
 * Carries the one-time token, never the model.
 */
class SignupInviteNotification extends Notification
{
    private readonly string $url;

    private readonly string $expiresAt;

    public function __construct(Signup $signup, string $token)
    {
        $this->url = url("/signup/{$signup->id}?token={$token}");
        $this->expiresAt = $signup->expires_at?->toDayDateTimeString() ?? '';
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
        $app = (string) config('app.name');

        return (new MailMessage)
            ->subject(__('hosted.mail.subject', ['app' => $app]))
            ->line(__('hosted.mail.line', ['app' => $app]))
            ->action(__('hosted.mail.action'), $this->url)
            ->line(__('hosted.mail.expires', ['date' => $this->expiresAt]));
    }
}
