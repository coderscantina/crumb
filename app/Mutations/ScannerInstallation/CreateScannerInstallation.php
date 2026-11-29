<?php

declare(strict_types=1);

namespace App\Mutations\ScannerInstallation;

use App\Data\CreateScannerInstallationArgs;
use App\Data\ScannerInstallationData;
use App\Data\ScannerSecretData;
use App\Models\ScannerInstallation;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Lets a scanner worker pull jobs, like `php artisan scanner:install`, and
 * answers with the URL, token and signing secret it runs with. Neither the
 * token nor the secret is shown again: only the token's hash is stored.
 * Root only.
 *
 * @extends Mutation<CreateScannerInstallationArgs>
 */
#[ReactiveMutation('scannerInstallations.create', result: ScannerSecretData::class)]
final class CreateScannerInstallation extends Mutation
{
    public static function args(): string
    {
        return CreateScannerInstallationArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('create', ScannerInstallation::class);
    }

    public function handle(Data $args): ScannerSecretData
    {
        [$installation, $token] = ScannerInstallation::issue($args->name);

        return new ScannerSecretData(
            installation: ScannerInstallationData::fromModel($installation),
            url: rtrim((string) config('app.url'), '/'),
            token: $token,
            secret: $installation->secret,
        );
    }
}
