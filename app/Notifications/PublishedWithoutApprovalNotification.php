<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Notifications\Attributes\NotificationType;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Tells a client's people who approve that a publish went live without
 * them, because nothing in it is something a visitor would notice
 * (decision 0003, amendment of 2026-11-29). Inbox only unless they choose
 * mail.
 */
#[NotificationType(
    key: 'publishing.published_without_approval',
    group: 'publishing',
    channels: ['mail'],
    default: [],
)]
class PublishedWithoutApprovalNotification extends AppNotification
{
    public function __construct(
        private readonly string $projectId,
        private readonly string $project,
        private readonly int $version,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'projectId' => $this->projectId,
            'project' => $this->project,
            'version' => $this->version,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $values = ['project' => $this->project, 'version' => $this->version];

        return (new MailMessage)
            ->subject(__('notifications.publishedWithoutApproval.title', $values))
            ->line(__('notifications.publishedWithoutApproval.body', $values))
            ->action(__('notifications.publishedWithoutApproval.action'), url("/projects/{$this->projectId}"));
    }
}
