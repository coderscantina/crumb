<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Someone on the way to a team of their own on hosted crumb (decision 0013):
 * on the waitlist until an operator invites them, then holding a one-time
 * token until they complete the signup, which creates the team. Only the
 * token's hash is stored.
 *
 * @property string $id
 * @property string $email
 * @property string|null $name
 * @property string|null $agency
 * @property string|null $note
 * @property string|null $token_hash
 * @property Carbon|null $invited_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $completed_at
 * @property string|null $team_id
 */
#[Fillable(['email', 'name', 'agency', 'note'])]
#[Hidden(['token_hash'])]
class Signup extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'invited_at' => 'datetime',
            'expires_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** Invited, not yet used and not expired. */
    public function isOpen(): bool
    {
        return $this->token_hash !== null && $this->completed_at === null && $this->expires_at?->isFuture() === true;
    }

    public function tokenMatches(string $token): bool
    {
        return $this->token_hash !== null && hash_equals($this->token_hash, hash('sha256', $token));
    }
}
