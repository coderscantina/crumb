<?php

declare(strict_types=1);

namespace App\Mutations\Scan;

use App\Data\ProjectArgs;
use App\Data\ScanOverviewData;
use App\Data\UpdateBasicAuthScanArgs;
use App\Models\Project;
use App\Models\ScanSettings;
use App\Queries\Scan\ScanOverview;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Stores or removes the basic auth credentials a test environment's staging
 * site asks for (0026). Encrypted at rest; scans send them only to the
 * environment's own domains. Production has none: its site is public.
 *
 * @extends Mutation<UpdateBasicAuthScanArgs>
 */
#[ReactiveMutation('scans.updateBasicAuth', result: ScanOverviewData::class)]
final class UpdateBasicAuthScan extends Mutation
{
    public static function args(): string
    {
        return UpdateBasicAuthScanArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('update', Project::query()->findOrFail($args->projectId));
    }

    public function handle(Data $args): ScanOverviewData
    {
        $project = $this->lock(Project::query()->findOrFail($args->projectId));

        if (! $project->isTest()) {
            throw ValidationException::withMessages(['projectId' => __('scans.basicAuth.testOnly')]);
        }

        $settings = ScanSettings::for($project);
        $settings->basic_auth = $args->username === null || $args->password === null
            ? null
            : ['username' => $args->username, 'password' => $args->password];
        $settings->save();

        return app(ScanOverview::class)->handle(new ProjectArgs($project->id));
    }
}
