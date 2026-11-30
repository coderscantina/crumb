<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * What a promote of a test environment does to production (0026).
 * `changes` is what production's visitors get against its live version,
 * `asksAgain` whether they are asked again, `problems` what blocks the
 * publish. `productionChanges` is what production published since the
 * environment was created or last promoted (`since`), which a promote
 * overwrites unless it was redone in the environment; `productionPublishes`
 * are those publishes.
 */
#[TypeScript]
final class PromoteReviewData extends Data
{
    /**
     * @param  array<int, PublishChangeData>  $changes
     * @param  array<int, string>  $problems  translation keys
     * @param  array<int, PublishChangeData>  $productionChanges
     * @param  array<int, PublicationData>  $productionPublishes
     */
    public function __construct(
        public string $productionId,
        #[DataCollectionOf(PublishChangeData::class)]
        public array $changes,
        public bool $asksAgain,
        public array $problems,
        public bool $unchanged,
        public string $since,
        #[DataCollectionOf(PublishChangeData::class)]
        public array $productionChanges,
        #[DataCollectionOf(PublicationData::class)]
        public array $productionPublishes,
    ) {}
}
