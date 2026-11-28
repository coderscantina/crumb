<?php

declare(strict_types=1);

namespace App\Queries\Project;

use App\Data\LocaleSourceData;
use App\Models\Project;
use App\Support\LocaleSources;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\NoArgs;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * The shipped texts of every locale crumb offers, which a project's
 * overrides sit on top of. They change only with a deploy.
 *
 * @extends Query<NoArgs>
 */
#[ReactiveQuery('projects.textSources', result: LocaleSourceData::class, list: true)]
final class ListTextSources extends Query
{
    public function __construct(private readonly LocaleSources $sources) {}

    public static function args(): string
    {
        return NoArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('viewAny', Project::class);
    }

    /**
     * @return Collection<int, LocaleSourceData>
     */
    public function handle(Data $args): mixed
    {
        return collect($this->sources->all())->map(fn (array $source): LocaleSourceData => new LocaleSourceData(
            locale: $source['locale'],
            reviewed: $source['reviewed'],
            banner: $source['banner'],
            categories: $source['categories'],
            services: $source['services'],
        ))->values();
    }
}
