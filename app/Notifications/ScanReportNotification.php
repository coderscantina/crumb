<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Notifications\Attributes\NotificationType;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * The weekly scan report a person asked for on a project's scans: every
 * project it covers with its latest finished scan, clean ones included,
 * and a signed link to each report that opens without signing in. Sent by
 * `scans:reports` to subscribers only (ScanReportSubscription).
 */
#[NotificationType(
    key: 'scans.report',
    group: 'scans',
    channels: ['mail'],
    default: ['mail'],
)]
class ScanReportNotification extends AppNotification
{
    /**
     * `violations` and `url` are null for a project not scanned yet.
     *
     * @param  list<array{projectId: string, project: string, violations: int|null, finishedAt: string|null, url: string|null}>  $projects
     */
    public function __construct(private readonly array $projects) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'count' => count($this->projects),
            'violations' => count(array_filter($this->projects, fn (array $project): bool => ($project['violations'] ?? 0) > 0)),
            // The signed links stay in the email; the inbox leads to the projects.
            'projects' => array_map(fn (array $project): array => [
                'projectId' => $project['projectId'],
                'project' => $project['project'],
                'violations' => $project['violations'],
            ], $this->projects),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(__('notifications.scanReport.title'))
            ->line(__('notifications.scanReport.intro'));

        foreach ($this->projects as $project) {
            $name = addcslashes($project['project'], '[]()*_\\`');
            $line = match (true) {
                $project['violations'] === null => __('notifications.scanReport.never', ['project' => $name]),
                $project['violations'] === 0 => __('notifications.scanReport.clean', ['project' => $name]),
                default => trans_choice('notifications.scanReport.violations', $project['violations'], ['project' => $name, 'count' => $project['violations']]),
            };
            $mail->line($project['url'] === null ? $line : "{$line} [".__('notifications.scanReport.open')."]({$project['url']})");
        }

        return $mail->line(__('notifications.scanReport.outro'));
    }
}
