<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Concerns\BelongsToTeam;
use App\Models\User;
use App\Services\Auth\AuthorizationService;
use Illuminate\Database\Eloquent\Model;

/**
 * Base policy for resources whose abilities follow the standard
 * `<resource>.view` / `<resource>.manage` mapping with no per-model rules.
 * Concrete policies only declare `$resource`.
 *
 * Do not extend this when a policy has real per-model logic (ownership,
 * state checks). Inheriting create() or update() from here would flip a
 * denial into an allow; write the methods out instead.
 */
abstract class ResourcePolicy
{
    protected string $resource;

    public function viewAny(User $user): bool
    {
        return $this->can($user, "{$this->resource}.view");
    }

    public function view(User $user, mixed $model): bool
    {
        return $this->can($user, "{$this->resource}.view", $model);
    }

    public function create(User $user): bool
    {
        return $this->can($user, "{$this->resource}.manage");
    }

    public function update(User $user, mixed $model): bool
    {
        return $this->can($user, "{$this->resource}.manage", $model);
    }

    public function delete(User $user, mixed $model): bool
    {
        return $this->can($user, "{$this->resource}.manage", $model);
    }

    /**
     * A row of a team is checked against the user's role in that team, not
     * the current one, so a row that reached a policy from elsewhere still
     * gets the right answer.
     */
    protected function can(User $user, string $ability, mixed $model = null): bool
    {
        $team = $model instanceof Model && in_array(BelongsToTeam::class, class_uses_recursive($model), true)
            ? (string) $model->getAttribute('team_id')
            : null;

        return app(AuthorizationService::class)->can($user, $ability, $team);
    }
}
