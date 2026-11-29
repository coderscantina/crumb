<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use App\Services\Auth\AuthorizationService;
use App\Support\CurrentTeam;
use Illuminate\Support\Facades\Gate;

/**
 * Consent records follow `consent.view` in the records' team, and a client's
 * person is narrowed like everywhere else (decision 0003): they read the
 * records of their own client's projects only. Nobody changes a record.
 */
class ConsentRecordPolicy
{
    public function __construct(private readonly AuthorizationService $authorization) {}

    /**
     * Looking a consent ID up across the team, or across one client when
     * `$clientId` is given. A client's person must name their own client.
     */
    public function lookup(User $user, ?string $clientId): bool
    {
        $own = $user->clientIdIn(app(CurrentTeam::class)->id());

        return $this->authorization->can($user, 'consent.view') && ($own === null || $own === $clientId);
    }

    /** Every project of the team at once, which a client's person never sees. */
    public function viewTeam(User $user): bool
    {
        return $this->authorization->can($user, 'consent.view') && $user->clientIdIn(app(CurrentTeam::class)->id()) === null;
    }

    public function viewProject(User $user, Project $project): bool
    {
        return $this->authorization->can($user, 'consent.view', $project->team_id) && Gate::forUser($user)->allows('view', $project);
    }

    public function viewClient(User $user, Client $client): bool
    {
        $own = $user->clientIdIn($client->team_id);

        return $this->authorization->can($user, 'consent.view', $client->team_id) && ($own === null || $own === $client->id);
    }
}
