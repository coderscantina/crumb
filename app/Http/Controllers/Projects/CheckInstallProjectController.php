<?php

declare(strict_types=1);

namespace App\Http\Controllers\Projects;

use App\Actions\Projects\CheckInstallProject;
use App\Data\ProjectData;
use App\Http\Controllers\Controller;
use App\Models\Project;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/projects/{project}/install-check: fetches each of the project's
 * domains and records whether its home page loads the pointer file. REST
 * rather than a mutation, because it waits on other people's servers and
 * must not hold a transaction open while it does.
 */
final class CheckInstallProjectController extends Controller
{
    public function __invoke(Project $project, CheckInstallProject $action): JsonResponse
    {
        $this->authorize('view', $project);

        $action->execute($project);

        // 200, not the 201 a posted Data object answers with: nothing new exists.
        return response()->json(ProjectData::fromModel($project->refresh()->load(ProjectData::WITH)));
    }
}
