<?php

declare(strict_types=1);

namespace App\Actions\Publishing;

use App\Enums\ClientRights;
use App\Enums\PublicationStatus;
use App\Models\Membership;
use App\Models\Project;
use App\Models\Publication;
use App\Models\User;
use App\Notifications\ApprovalRequestedNotification;
use App\Notifications\PublishApprovedNotification;
use App\Notifications\PublishDeclinedNotification;
use App\Notifications\PublishedWithoutApprovalNotification;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Publishing a project, with the optional approval step (decision 0003).
 * A request compiles the project as it is now. For a client with the
 * `approve` right it waits for one of the client's people; otherwise it is
 * written at once. Either way an older waiting request is superseded, so
 * there is at most one thing to approve.
 *
 * A request that changes nothing a visitor would notice skips the wait and
 * the client's people are told afterwards (0003, amendment of 2026-11-29).
 * Asking every visitor again by hand takes a reason and always waits: the
 * client's visitors notice it (0028).
 * The client's people are asked by notification, and the person who asked
 * hears back once they decide, if they can still see the project then. A
 * test environment never waits (0026): its way to visitors is a promote,
 * which publishes production.
 */
final readonly class Publish
{
    public function __construct(
        private CompileProject $compile,
        private WritePublication $write,
        private DescribeChanges $describe,
    ) {}

    public function request(Project $project, User $by, ?string $askAgainReason = null): Publication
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
            'catalog' => $project->catalogVersions(),
            'requested_by' => $by->id,
            'ask_again_reason' => $askAgainReason,
        ]);
        $publication->team_id = $project->team_id;

        $waits = ! $project->isTest() && $project->client->rights === ClientRights::Approve && $by->clientIdIn($project->team_id) === null;
        $live = $project->livePublication()->first();
        $version = ($live->config_version ?? 0) + 1;
        $unnoticed = $live !== null && $askAgainReason === null && $this->describe->execute($live->config, $live->locales, $compiled->config, $compiled->locales, $live->catalog ?? [], $publication->catalog ?? []) === [];

        if ($waits && ! $unnoticed) {
            $publication->save();
            $this->notify($project, new ApprovalRequestedNotification($project->id, $project->name, $version, $by->name));

            return $publication;
        }

        $written = $this->write->execute($project, $publication, $compiled);

        if ($waits) {
            $this->notify($project, new PublishedWithoutApprovalNotification($project->id, $project->name, (int) $written->config_version));
        }

        return $written;
    }

    /** Writes the files exactly as they were compiled for the request. */
    public function approve(Publication $publication, User $by): Publication
    {
        $this->assertPending($publication);
        $publication->decided_by = $by->id;
        $publication->decided_at = now();

        $written = $this->write->execute($publication->project, $publication, new Compiled(
            config: $publication->config,
            locales: $publication->locales,
            scope: $publication->scope,
            problems: [],
        ));
        $this->tellRequester($written, $by, (int) $written->config_version, approved: true);

        return $written;
    }

    public function reject(Publication $publication, User $by, ?string $reason = null): Publication
    {
        $this->assertPending($publication);

        $publication->status = PublicationStatus::Rejected;
        $publication->decided_by = $by->id;
        $publication->decided_at = now();
        $publication->decline_reason = $reason;
        $publication->save();

        $live = $publication->project->livePublication()->first();
        $this->tellRequester($publication, $by, ($live->config_version ?? 0) + 1, approved: false);

        return $publication;
    }

    /**
     * The client's people who may approve this project's publishes, told once
     * the transaction commits, so a rolled back publish tells nobody.
     */
    private function notify(Project $project, ApprovalRequestedNotification|PublishedWithoutApprovalNotification $notification): void
    {
        $people = Membership::query()->withoutTeamScope()
            ->where('team_id', $project->team_id)
            ->where('client_id', $project->client_id)
            ->with('user')
            ->get()
            ->map(fn (Membership $membership): ?User => $membership->user)
            ->filter(fn (?User $user): bool => $user !== null && Gate::forUser($user)->allows('approve', $project))
            ->values();

        Notification::send($people, $notification->afterCommit());
    }

    private function tellRequester(Publication $publication, User $by, int $version, bool $approved): void
    {
        $requester = $publication->requester;
        $project = $publication->project;

        // They may have left the team or become another client's person since
        // they asked. Membership is checked too: a root user passes every gate.
        if ($requester === null || $requester->is($by)
            || ! $requester->isMemberOf($project->team_id)
            || ! Gate::forUser($requester)->allows('view', $project)) {
            return;
        }

        $notification = $approved
            ? new PublishApprovedNotification($project->id, $project->name, $version, $by->name)
            : new PublishDeclinedNotification($project->id, $project->name, $version, $by->name, $publication->decline_reason);
        $requester->notify($notification->afterCommit());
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
