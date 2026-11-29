<?php

declare(strict_types=1);

namespace App\Queries\Branding;

use App\Data\BrandingData;
use App\Models\Branding;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\NoArgs;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * The current team's own branding, for the settings form. What the shell
 * shows comes resolved with `auth/me`.
 *
 * @extends Query<NoArgs>
 */
#[ReactiveQuery('branding.show', result: BrandingData::class)]
final class ShowBranding extends Query
{
    public static function args(): string
    {
        return NoArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('create', Branding::class);
    }

    public function handle(Data $args): BrandingData
    {
        return BrandingData::of(Branding::query()->first());
    }
}
