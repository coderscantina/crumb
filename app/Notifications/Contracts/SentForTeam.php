<?php

declare(strict_types=1);

namespace App\Notifications\Contracts;

/**
 * A notification that speaks for one team, such as an invite to it, and so
 * wears that team's brand even when the recipient has no account yet.
 */
interface SentForTeam
{
    public function brandTeamId(): string;
}
