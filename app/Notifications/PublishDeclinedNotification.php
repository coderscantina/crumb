<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Notifications\Attributes\NotificationType;

/** A publish the person asked for was declined; nothing changed. */
#[NotificationType(
    key: 'publishing.declined',
    group: 'publishing',
    channels: ['mail'],
    default: ['mail'],
)]
final class PublishDeclinedNotification extends ApprovalDecidedNotification
{
    protected function outcome(): string
    {
        return 'declined';
    }
}
