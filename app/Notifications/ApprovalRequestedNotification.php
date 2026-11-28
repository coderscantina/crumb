<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Notifications\Attributes\NotificationType;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Sent to a client's people who may approve, when the agency asks them to
 * approve a publish. The review is on the project's overview.
 */
#[NotificationType(
    key: 'publishing.approval_requested',
    group: 'publishing',
    channels: ['mail'],
    default: ['mail'],
)]
class ApprovalRequestedNotification extends AppNotification
{
    public function __construct(
        private readonly string $projectId,
        private readonly string $project,
        private readonly int $version,
        private readonly string $name,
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
            'name' => $this->name,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $values = ['project' => $this->project, 'version' => $this->version, 'name' => $this->name];

        return (new MailMessage)
            ->subject(__('notifications.approvalRequested.title', $values))
            ->line(__('notifications.approvalRequested.body', $values))
            ->action(__('notifications.approvalRequested.action'), url("/projects/{$this->projectId}"));
    }
}
