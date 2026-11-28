<?php

declare(strict_types=1);

namespace App\Mutations\Scan;

use App\Actions\Scanning\QueueScan;
use App\Data\ProjectArgs;
use App\Data\ScanData;
use App\Models\Project;
use App\Models\Scan;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Scans a project now, with the install's driver. A scan already queued or
 * running is returned instead of a second one.
 *
 * @extends Mutation<ProjectArgs>
 */
#[ReactiveMutation('scans.request', result: ScanData::class)]
final class RequestScan extends Mutation
{
    public function __construct(private readonly QueueScan $queue) {}

    public static function args(): string
    {
        return ProjectArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('update', Project::query()->findOrFail($args->projectId));
    }

    public function handle(Data $args): ScanData
    {
        $project = $this->lock(Project::query()->findOrFail($args->projectId));
        $user = Auth::user();
        assert($user instanceof User);

        return ScanData::fromModel($this->queue->execute($project, Scan::MANUAL, $user)->load('requester'));
    }
}
