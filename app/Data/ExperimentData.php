<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ExperimentStatus;
use App\Models\Experiment;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A banner experiment for the experiment tab: variant b's layout, position,
 * tokens and first-layer text overrides per locale, the share of new
 * visitors who see it, where it is and who moved it there.
 */
#[TypeScript]
final class ExperimentData extends Data
{
    /**
     * @param  array<string, array<string, string>>  $texts
     * @param  array<int, ExperimentStepData>  $trail
     */
    public function __construct(
        public string $id,
        public string $projectId,
        public ExperimentStatus $status,
        public int $split,
        public string $layout,
        public string $position,
        public ThemeTokensData $tokens,
        #[LiteralTypeScriptType('Record<string, Record<string, string>>')]
        public array $texts,
        public ?string $startedAt,
        public ?string $stoppedAt,
        #[DataCollectionOf(ExperimentStepData::class)]
        public array $trail,
    ) {}

    public static function fromModel(Experiment $experiment): self
    {
        return new self(
            id: $experiment->id,
            projectId: $experiment->project_id,
            status: $experiment->status(),
            split: $experiment->split,
            layout: $experiment->theme['layout'],
            position: $experiment->theme['position'],
            tokens: ThemeTokensData::from($experiment->theme['tokens']),
            texts: $experiment->texts,
            startedAt: $experiment->started_at?->toIso8601String(),
            stoppedAt: $experiment->stopped_at?->toIso8601String(),
            trail: ExperimentStepData::trail($experiment),
        );
    }
}
