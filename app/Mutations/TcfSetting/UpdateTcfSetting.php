<?php

declare(strict_types=1);

namespace App\Mutations\TcfSetting;

use App\Data\TcfServiceVendorArgs;
use App\Data\TcfSettingData;
use App\Data\UpdateTcfSettingArgs;
use App\Models\Project;
use App\Models\TcfList;
use App\Models\TcfSetting;
use App\Models\TcfVendorList;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Concurrency\VersionConflict;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Optional;

/**
 * Saves a project's TCF settings and which GVL vendor each of its services
 * belongs to. Turning TCF on needs the installation's CMP ID, a synced
 * Global Vendor List, at least one vendor from it and the publisher's
 * country (decision 0007). Ad tech providers must be on Google's list and
 * not on the GVL. The settings row is created on the first save; a setting
 * the request leaves out keeps its value.
 *
 * @extends Mutation<UpdateTcfSettingArgs>
 */
#[ReactiveMutation('tcfSettings.update', result: TcfSettingData::class)]
final class UpdateTcfSetting extends Mutation
{
    public static function args(): string
    {
        return UpdateTcfSettingArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('update', Project::query()->findOrFail($args->projectId));
    }

    /**
     * @throws VersionConflict
     */
    public function handle(Data $args): TcfSettingData
    {
        $project = Project::query()->with(['tcfSetting', 'services'])->findOrFail($args->projectId);
        $vendors = array_values(array_unique($args->vendors));
        sort($vendors);
        $atps = is_array($args->atps) ? self::sorted($args->atps) : $args->atps;
        $this->validate($project, $args, $vendors, $atps);

        $setting = $project->tcfSetting;
        if ($setting === null) {
            if ($args->version !== 0) {
                throw ValidationException::withMessages(['version' => __('projects.tcf.stale')]);
            }
            $setting = new TcfSetting(['project_id' => $project->id]);
            $setting->team_id = $project->team_id;
        } else {
            $setting = $this->lockVersion($setting, $args->version);
        }

        $setting->fill([
            'enabled' => $args->enabled,
            'vendors' => $vendors,
            'publisher_country_code' => $args->publisherCountryCode,
            ...self::given([
                'resurface_link' => $args->resurfaceLink,
                'atps' => $atps,
                'require_consent_purposes' => is_array($args->requireConsentPurposes) ? self::sorted($args->requireConsentPurposes) : $args->requireConsentPurposes,
            ]),
        ])->save();

        $chosen = collect($args->services)->mapWithKeys(fn (TcfServiceVendorArgs $service): array => [$service->id => $service->tcfVendor]);
        foreach ($project->services as $service) {
            if (! $chosen->has($service->id)) {
                continue;
            }
            $vendor = $chosen->get($service->id);
            if ($service->tcf_vendor !== $vendor) {
                $service->tcf_vendor = $vendor;
                $service->save();
            }
        }

        return TcfSettingData::fromProject($project->setRelation('tcfSetting', $setting));
    }

    /**
     * @param  array<int, int>  $ids
     * @return array<int, int>
     */
    private static function sorted(array $ids): array
    {
        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }

    /**
     * The settings the request gave, without the ones it left out.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function given(array $values): array
    {
        return array_filter($values, fn (mixed $value): bool => ! $value instanceof Optional);
    }

    /**
     * @param  array<int, int>  $vendors
     * @param  array<int, int>|Optional  $atps
     */
    private function validate(Project $project, UpdateTcfSettingArgs $args, array $vendors, array|Optional $atps): void
    {
        $errors = [];

        if ($args->enabled && config('crumb.tcf.cmp_id') === null) {
            $errors['enabled'] = __('projects.tcf.off');
        }

        $list = TcfVendorList::latest();
        if ($args->enabled && $list === null) {
            $errors['enabled'] = __('projects.tcf.noVendorList');
        }

        if ($list !== null) {
            $unknown = array_diff($vendors, array_keys($list->activeVendors()));
            if ($unknown !== []) {
                $errors['vendors'] = __('projects.tcf.unknownVendors', ['ids' => implode(', ', $unknown)]);
            }
        }
        if (is_array($atps) && $atps !== []) {
            $unknown = array_diff($atps, array_keys(TcfList::atps($list) ?? []));
            if ($unknown !== []) {
                $errors['atps'] = __('projects.tcf.unknownAtps', ['ids' => implode(', ', $unknown)]);
            }
        }
        if ($args->enabled && $vendors === []) {
            $errors['vendors'] = __('projects.tcf.noVendors');
        }
        if ($args->enabled && $args->publisherCountryCode === null) {
            $errors['publisherCountryCode'] = __('projects.tcf.country');
        }

        $services = $project->services->pluck('id')->all();
        foreach ($args->services as $service) {
            if (! in_array($service->id, $services, true)) {
                $errors['services'] = __('projects.tcf.service');
            } elseif ($service->tcfVendor !== null && ! in_array($service->tcfVendor, $vendors, true)) {
                $errors['services'] = __('projects.tcf.serviceVendor');
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
