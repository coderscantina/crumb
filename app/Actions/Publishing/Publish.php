<?php

declare(strict_types=1);

namespace App\Actions\Publishing;

use App\Enums\ClientRights;
use App\Enums\PublicationStatus;
use App\Models\Project;
use App\Models\Publication;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Publishing a project, with the optional approval step (decision 0003).
 * A request compiles the project as it is now. For a client with the
 * `approve` right it waits for one of the client's people; otherwise it is
 * written at once. Either way an older waiting request is superseded, so
 * there is at most one thing to approve.
 */
final readonly class Publish
{
    public function __construct(
        private CompileProject $compile,
        private WritePublication $write,
    ) {}

    public function request(Project $project, User $by): Publication
    {
        $compiled = $this->compile->execute($project);

        if ($compiled->problems !== []) {
            throw ValidationException::withMessages(['project' => array_map(__(...), $compiled->problems)]);
        }

        $this->supersedePending($project);

        $publication = new Publication([
            'project_id' => $project->id,
            'status' => PublicationStatus::Pending,
            'config' => $compiled->config,
            'locales' => $compiled->locales,
            'scope' => $compiled->scope,
            'requested_by' => $by->id,
        ]);
        $publication->team_id = $project->team_id;

        $needsApproval = $project->client->rights === ClientRights::Approve && $by->clientIdIn($project->team_id) === null;

        if ($needsApproval) {
            $publication->save();

            return $publication;
        }

        return $this->write->execute($project, $publication, $compiled);
    }

    /** Writes the files exactly as they were compiled for the request. */
    public function approve(Publication $publication, User $by): Publication
    {
        $this->assertPending($publication);
        $publication->decided_by = $by->id;
        $publication->decided_at = now();

        return $this->write->execute($publication->project, $publication, new Compiled(
            config: $publication->config,
            locales: $publication->locales,
            scope: $publication->scope,
            problems: [],
        ));
    }

    public function reject(Publication $publication, User $by): Publication
    {
        $this->assertPending($publication);

        $publication->status = PublicationStatus::Rejected;
        $publication->decided_by = $by->id;
        $publication->decided_at = now();
        $publication->save();

        return $publication;
    }

    private function supersedePending(Project $project): void
    {
        $project->publications()
            ->where('status', PublicationStatus::Pending)
            ->get()
            ->each(function (Publication $pending): void {
                $pending->status = PublicationStatus::Superseded;
                $pending->save();
            });
    }

    private function assertPending(Publication $publication): void
    {
        if ($publication->status !== PublicationStatus::Pending) {
            throw ValidationException::withMessages(['id' => __('projects.publishing.nothingPending')]);
        }
    }
}
