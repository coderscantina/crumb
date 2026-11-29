<?php

declare(strict_types=1);

namespace App\Queries\TcfSetting;

use App\Data\ProjectArgs;
use App\Data\TcfSettingData;
use App\Models\Project;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\Dep;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * A project's TCF settings, its services' TCF vendors, and whether the
 * installation offers TCF at all, for the TCF tab.
 *
 * @extends Query<ProjectArgs>
 */
#[ReactiveQuery('tcfSettings.show', result: TcfSettingData::class)]
final class ShowTcfSetting extends Query
{
    public static function args(): string
    {
        return ProjectArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('view', Project::query()->findOrFail($args->projectId));
    }

    /**
     * @return array<int, Dep>
     */
    public function reads(Data $args): array
    {
        return [
            Dep::eq('tcf_settings', 'project_id', $args->projectId),
            Dep::eq('services', 'project_id', $args->projectId),
            Dep::table('tcf_vendor_lists'),
            Dep::table('tcf_lists'),
            Dep::table('tcf_suspensions'),
        ];
    }

    public function handle(Data $args): TcfSettingData
    {
        return TcfSettingData::fromProject(Project::query()->with(['tcfSetting', 'services'])->findOrFail($args->projectId));
    }
}
