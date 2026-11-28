<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClientRights;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToTeam;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Kit\Reactive\Concurrency\Versioned;

/**
 * An agency's customer with its own projects. Its people are memberships of
 * the team with the client role and this client's id; `rights` is what they
 * may do with its projects (decision 0003).
 *
 * @property string $id
 * @property string $team_id
 * @property string $name
 * @property ClientRights $rights
 * @property int $version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'rights'])]
class Client extends Model
{
    // Every change lands in audit_entries: the history a <RecordHistory>
    // shows, and what webhooks are sent from.
    use Auditable;

    // A team's row: queries see the current team only, another team's id
    // is a 404, and a new row lands in the current team.
    use BelongsToTeam;

    /** @use HasFactory<ClientFactory> */
    use HasFactory;

    use Versioned;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['rights' => ClientRights::class];
    }

    /**
     * @return HasMany<Project, $this>
     */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /**
     * The client's people: memberships of its team that name it.
     *
     * @return HasMany<Membership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }
}
