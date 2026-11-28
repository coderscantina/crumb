<?php

declare(strict_types=1);

namespace App\Queries\ConsentSetting;

use App\Data\ConsentSettingData;
use App\Models\ConsentSetting;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\NoArgs;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * The current team's consent settings: how long its records are kept.
 *
 * @extends Query<NoArgs>
 */
#[ReactiveQuery('consentSettings.show', result: ConsentSettingData::class)]
final class ShowConsentSetting extends Query
{
    public static function args(): string
    {
        return NoArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('viewAny', ConsentSetting::class);
    }

    public function handle(Data $args): ConsentSettingData
    {
        return ConsentSettingData::of(ConsentSetting::query()->first());
    }
}
