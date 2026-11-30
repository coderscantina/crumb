<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ClientRights;
use App\Models\Project;
use App\Models\User;
use App\Services\Auth\AuthorizationService;
use App\Support\CurrentTeam;

/**
 * Projects follow the abilities of the person's role in the project's team,
 * and a client's person is narrowed further (decision 0003): they reach their
 * own client's projects only, edit and publish them only when the client has
 * the `edit` right, and approve a waiting publish only with `approve`.
 * Creating, deleting, copying settings and moving projects between clients
 * stays with the agency. A test environment (0026) is created, deleted and
 * published with the right to edit the project; promoting it to production
 * is a publish of production.
 */
class ProjectPolicy
{
    public function __construct(private readonly AuthorizationService $authorization) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->can($user, 'projects.view');
    }

    public function view(User $user, Project $project): bool
    {
        return $this->authorization->can($user, 'projects.view', $project->team_id) && $this->reaches($user, $project);
    }

    public function create(User $user): bool
    {
        return $this->authorization->can($user, 'projects.manage')
            && $user->clientIdIn(app(CurrentTeam::class)->id()) === null;
    }

    public function update(User $user, Project $project): bool
    {
        return $this->authorization->can($user, 'projects.manage', $project->team_id) && $this->edits($user, $project);
    }

    public function delete(User $user, Project $project): bool
    {
        if ($project->isTest()) {
            return $this->update($user, $project);
        }

        return $this->authorization->can($user, 'projects.manage', $project->team_id)
            && $user->clientIdIn($project->team_id) === null;
    }

    /**
     * Copying settings from or onto a project, and making it the team's
     * template, stays with the agency.
     */
    public function copySettings(User $user, Project $project): bool
    {
        return $this->update($user, $project) && $user->clientIdIn($project->team_id) === null;
    }

    public function publish(User $user, Project $project): bool
    {
        if ($project->isTest()) {
            return $this->update($user, $project);
        }

        return $this->authorization->can($user, 'projects.publish', $project->team_id) && $this->edits($user, $project);
    }

    /** Only the client's own people approve, and only when the client asked to. */
    public function approve(User $user, Project $project): bool
    {
        return $this->authorization->can($user, 'projects.view', $project->team_id)
            && $user->clientIdIn($project->team_id) === $project->client_id
            && $project->client->rights === ClientRights::Approve;
    }

    private function reaches(User $user, Project $project): bool
    {
        $client = $user->clientIdIn($project->team_id);

        return $client === null || $client === $project->client_id;
    }

    private function edits(User $user, Project $project): bool
    {
        $client = $user->clientIdIn($project->team_id);

        return $client === null || ($client === $project->client_id && $project->client->rights === ClientRights::Edit);
    }
}
