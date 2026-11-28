<?php

declare(strict_types=1);

namespace App\Mutations\ConsentSetting;

use App\Data\ConsentSettingData;
use App\Data\UpdateConsentSettingArgs;
use App\Models\ConsentSetting;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Sets how many months the current team keeps consent records. A shorter
 * retention deletes the older records on the next daily purge.
 *
 * @extends Mutation<UpdateConsentSettingArgs>
 */
#[ReactiveMutation('consentSettings.update', result: ConsentSettingData::class)]
final class UpdateConsentSetting extends Mutation
{
    public static function args(): string
    {
        return UpdateConsentSettingArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('create', ConsentSetting::class);
    }

    public function handle(Data $args): ConsentSettingData
    {
        $settings = ConsentSetting::query()->firstOrNew();
        $settings->retention_months = $args->retentionMonths;
        $settings->save();

        return ConsentSettingData::of($settings);
    }
}
