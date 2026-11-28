<?php

declare(strict_types=1);

namespace App\Mutations\Scan;

use App\Data\ProjectArgs;
use App\Data\ScanOverviewData;
use App\Data\UpdateScanSettingsArgs;
use App\Models\Project;
use App\Models\ScanSettings;
use App\Queries\Scan\ScanOverview;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Sets whether a project is scanned weekly and where its scans start. An
 * empty list goes back to each domain's home page. A start URL must be on
 * one of the project's domains, so a scan never visits someone else's site.
 *
 * @extends Mutation<UpdateScanSettingsArgs>
 */
#[ReactiveMutation('scans.updateSettings', result: ScanOverviewData::class)]
final class UpdateScanSettings extends Mutation
{
    public static function args(): string
    {
        return UpdateScanSettingsArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('update', Project::query()->findOrFail($args->projectId));
    }

    public function handle(Data $args): ScanOverviewData
    {
        $project = $this->lock(Project::query()->findOrFail($args->projectId));

        foreach ($args->startUrls as $index => $url) {
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            if (! array_any($project->domains, fn (string $domain): bool => $host === $domain || str_ends_with($host, ".{$domain}"))) {
                throw ValidationException::withMessages(["startUrls.{$index}" => __('scans.start_url')]);
            }
        }

        $settings = ScanSettings::for($project);
        $settings->fill(['start_urls' => array_values($args->startUrls), 'weekly' => $args->weekly])->save();

        return app(ScanOverview::class)->handle(new ProjectArgs($project->id));
    }
}
