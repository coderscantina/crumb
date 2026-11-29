<?php

declare(strict_types=1);

namespace App\Queries\Project;

use App\Data\LocaleSourceData;
use App\Enums\TranslationState;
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
 * overrides sit on top of, with the texts and TCF labels that are still
 * unchecked AI drafts. They change only with a deploy, or when the
 * translation editor writes a file.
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
            drafts: self::drafts($source['review'] ?? []),
            tcfDrafts: self::drafts(self::tcfReview($source['locale'])),
        ))->values();
    }

    /**
     * The paths of a review map that are still an AI draft.
     *
     * @param  array<string, array{state: string, revision: string}>  $review
     * @return array<int, string>
     */
    private static function drafts(array $review): array
    {
        return array_keys(array_filter($review, fn (array $entry): bool => $entry['state'] === TranslationState::AiDraft->value));
    }

    /**
     * The review map of a locale's TCF labels, locales/tcf/<locale>.json.
     *
     * @return array<string, array{state: string, revision: string}>
     */
    private static function tcfReview(string $locale): array
    {
        $file = rtrim((string) config('crumb.locales_path'), '/')."/tcf/{$locale}.json";
        if (! is_file($file)) {
            return [];
        }

        /** @var array{review?: array<string, array{state: string, revision: string}>} $source */
        $source = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

        return $source['review'] ?? [];
    }
}
