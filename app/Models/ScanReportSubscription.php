<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A person's opt-in to the weekly scan report email: of one project, or of
 * every project of one client. Exactly one of `project_id` and `client_id`
 * is set.
 *
 * @property string $id
 * @property string $team_id
 * @property string $user_id
 * @property string|null $project_id
 * @property string|null $client_id
 */
#[Fillable(['user_id', 'project_id', 'client_id'])]
class ScanReportSubscription extends Model
{
    use BelongsToTeam;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
