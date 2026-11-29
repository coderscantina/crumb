<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Sent to the person who asked for a publish, once one of the client's
 * people approved it (it is live) or declined it (nothing changed). Two
 * types, so each reads as one sentence in the inbox and has its own
 * preference.
 */
abstract class ApprovalDecidedNotification extends AppNotification
{
    public function __construct(
        protected readonly string $projectId,
        protected readonly string $project,
        protected readonly int $version,
        protected readonly string $name,
    ) {}

    /** `approved` or `declined`, the mail's translation keys. */
    abstract protected function outcome(): string;

    /**
     * Mail lines between the outcome and the button.
     *
     * @return array<int, string|Htmlable>
     */
    protected function details(): array
    {
        return [];
    }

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
        $outcome = $this->outcome();
        $values = ['project' => $this->project, 'version' => $this->version, 'name' => $this->name];

        return (new MailMessage)
            ->subject(__("notifications.approvalDecided.{$outcome}.title", $values))
            ->line(__("notifications.approvalDecided.{$outcome}.body", $values))
            ->lines($this->details())
            ->action(__('notifications.approvalDecided.action'), url("/projects/{$this->projectId}"));
    }
}
