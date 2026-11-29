<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Notifications\Attributes\NotificationType;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Sent to whoever sent the invite, once it has been accepted.
 */
#[NotificationType(
    key: 'people.invite_accepted',
    group: 'people',
    channels: ['mail'],
    default: ['mail'],
)]
class InviteAcceptedNotification extends AppNotification
{
    public function __construct(
        private readonly string $name,
        private readonly string $email,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'name' => $this->name,
            'email' => $this->email,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title())
            ->line($this->body())
            ->action(__('notifications.inviteAccepted.action'), url('/settings/users'));
    }

    private function title(): string
    {
        return __('notifications.inviteAccepted.title');
    }

    private function body(): string
    {
        return __('notifications.inviteAccepted.body', ['name' => $this->name, 'email' => $this->email]);
    }
}
