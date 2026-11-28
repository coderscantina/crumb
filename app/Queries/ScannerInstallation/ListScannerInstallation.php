<?php

declare(strict_types=1);

namespace App\Queries\ScannerInstallation;

use App\Data\ScannerInstallationData;
use App\Models\ScannerInstallation;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\NoArgs;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * Every scanner worker allowed to pull jobs, newest first, with when each
 * last polled. Install-wide, not per team. Root only.
 *
 * @extends Query<NoArgs>
 */
#[ReactiveQuery('scannerInstallations.list', result: ScannerInstallationData::class, list: true)]
final class ListScannerInstallation extends Query
{
    public static function args(): string
    {
        return NoArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('viewAny', ScannerInstallation::class);
    }

    public function handle(Data $args): mixed
    {
        return ScannerInstallationData::collect(ScannerInstallation::query()->latest('id')->get());
    }
}
