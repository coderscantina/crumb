<?php

declare(strict_types=1);

namespace App\Queries\TcfSuspension;

use App\Data\TcfSuspensionData;
use App\Models\TcfSuspension;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\NoArgs;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * Every TCF suspension on the install, active ones first, then the latest
 * lifted ones: the operator's record of who suspended which publisher and
 * why. Root only.
 *
 * @extends Query<NoArgs>
 */
#[ReactiveQuery('tcfSuspensions.list', result: TcfSuspensionData::class, list: true)]
final class ListTcfSuspension extends Query
{
    public static function args(): string
    {
        return NoArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('viewAny', TcfSuspension::class);
    }

    public function handle(Data $args): mixed
    {
        return TcfSuspensionData::collect(
            TcfSuspension::query()
                ->with(['team', 'project', 'suspender'])
                ->orderByRaw('lifted_at is not null')
                ->orderByDesc('id')
                ->limit(100)
                ->get(),
        );
    }
}
