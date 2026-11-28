<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A person in a team, with their role there. A person can belong to several
 * teams and has one role in each; abilities are always read for one team.
 *
 * @property string $id
 * @property string $team_id
 * @property string $user_id
 * @property string $role_id
 * @property string|null $client_id set for a client's person, who sees that client's projects only
 */
#[Fillable(['team_id', 'user_id', 'role_id', 'client_id'])]
class Membership extends Model
{
    use BelongsToTeam;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }
}
