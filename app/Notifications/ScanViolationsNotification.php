<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Notifications\Attributes\NotificationType;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Sent to the agency's people when a scan finds something set before
 * consent that is not a necessary service.
 */
#[NotificationType(
    key: 'scans.violations',
    group: 'scans',
    channels: ['mail'],
    default: ['mail'],
)]
class ScanViolationsNotification extends AppNotification
{
    public function __construct(
        private readonly string $projectId,
        private readonly string $project,
        private readonly string $scanId,
        private readonly int $count,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'projectId' => $this->projectId,
            'project' => $this->project,
            'scanId' => $this->scanId,
            'count' => $this->count,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('notifications.scanViolations.title', ['project' => $this->project]))
            ->line(trans_choice('notifications.scanViolations.body', $this->count, ['count' => $this->count, 'project' => $this->project]))
            ->action(__('notifications.scanViolations.action'), url("/projects/{$this->projectId}?tab=scans"));
    }
}
