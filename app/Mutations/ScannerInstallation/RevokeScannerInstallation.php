<?php

declare(strict_types=1);

namespace App\Mutations\ScannerInstallation;

use App\Data\IdArgs;
use App\Models\ScannerInstallation;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Stops a scanner worker from pulling jobs and posting results, like
 * `php artisan scanner:revoke`. A scan it had claimed is handed out again
 * once its claim times out. Root only.
 *
 * @extends Mutation<IdArgs>
 */
#[ReactiveMutation('scannerInstallations.revoke')]
final class RevokeScannerInstallation extends Mutation
{
    public static function args(): string
    {
        return IdArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('delete', ScannerInstallation::query()->findOrFail($args->id));
    }

    public function handle(Data $args): bool
    {
        return (bool) ScannerInstallation::query()->findOrFail($args->id)->delete();
    }
}
