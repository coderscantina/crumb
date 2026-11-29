<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Notifications\Attributes\NotificationType;

/** A publish the person asked for was approved and is live. */
#[NotificationType(
    key: 'publishing.approved',
    group: 'publishing',
    channels: ['mail'],
    default: ['mail'],
)]
final class PublishApprovedNotification extends ApprovalDecidedNotification
{
    protected function outcome(): string
    {
        return 'approved';
    }
}
