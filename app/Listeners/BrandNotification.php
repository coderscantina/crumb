<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Models\User;
use App\Notifications\Contracts\SentForTeam;
use App\Support\Brand;
use App\Support\MailBrand;
use Illuminate\Notifications\Events\NotificationSending;

/**
 * Picks the brand a notification goes out in, before its channel renders
 * it: the team it speaks for, else the recipient's team, else the install.
 * A client's person reads their agency's name, never crumb's.
 */
final class BrandNotification
{
    public function handle(NotificationSending $event): void
    {
        app(MailBrand::class)->use(match (true) {
            $event->notification instanceof SentForTeam => Brand::forTeam($event->notification->brandTeamId()),
            $event->notifiable instanceof User => Brand::forUser($event->notifiable),
            default => Brand::install(),
        });
    }
}
