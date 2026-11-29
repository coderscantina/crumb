<?php

declare(strict_types=1);

namespace App\Mutations\Branding;

use App\Data\BrandingData;
use App\Data\UpdateBrandingArgs;
use App\Models\Branding;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Sets the current team's name, accent and support contact. The logo is an
 * upload and goes through POST /api/brandings/logo.
 *
 * @extends Mutation<UpdateBrandingArgs>
 */
#[ReactiveMutation('branding.update', result: BrandingData::class)]
final class UpdateBranding extends Mutation
{
    public static function args(): string
    {
        return UpdateBrandingArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('create', Branding::class);
    }

    public function handle(Data $args): BrandingData
    {
        $branding = Branding::query()->firstOrNew();
        $branding->fill([
            'name' => $args->name,
            'accent' => $args->accent === null ? null : strtolower($args->accent),
            'support_email' => $args->supportEmail,
            'support_url' => $args->supportUrl,
        ]);
        $branding->save();

        return BrandingData::of($branding);
    }
}
