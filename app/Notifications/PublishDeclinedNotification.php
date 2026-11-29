<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Notifications\Attributes\NotificationType;
use Illuminate\Support\HtmlString;

/**
 * A publish the person asked for was declined; nothing changed. Carries the
 * reason when the client gave one.
 */
#[NotificationType(
    key: 'publishing.declined',
    group: 'publishing',
    channels: ['mail'],
    default: ['mail'],
)]
final class PublishDeclinedNotification extends ApprovalDecidedNotification
{
    public function __construct(
        string $projectId,
        string $project,
        int $version,
        string $name,
        private readonly ?string $reason = null,
    ) {
        parent::__construct($projectId, $project, $version, $name);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $data = parent::toArray($notifiable);

        return $this->reason === null ? $data : [...$data, 'reason' => $this->reason];
    }

    protected function details(): array
    {
        return $this->reason === null ? [] : [
            __('notifications.approvalDecided.declined.reason', ['name' => $this->name]),
            $this->literal($this->reason),
        ];
    }

    protected function outcome(): string
    {
        return 'declined';
    }

    /**
     * What a person typed, as one paragraph of a Markdown mail. Their ASCII
     * punctuation goes in as entities, so it reads as typed in both parts and
     * never becomes a link, a heading or markup.
     */
    private function literal(string $text): HtmlString
    {
        $line = (string) preg_replace('/\s+/u', ' ', $text);

        return new HtmlString((string) preg_replace_callback(
            '/[!-\/:-@\[-`{-~]/',
            fn (array $match): string => '&#'.ord($match[0]).';',
            $line,
        ));
    }
}
