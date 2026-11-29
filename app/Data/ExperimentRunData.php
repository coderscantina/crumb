<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ExperimentStatus;
use App\Models\Experiment;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An experiment that started, for picking whose results to show. */
#[TypeScript]
final class ExperimentRunData extends Data
{
    /**
     * @param  array<int, ExperimentStepData>  $trail
     */
    public function __construct(
        public string $id,
        public ExperimentStatus $status,
        public int $split,
        public string $startedAt,
        public ?string $stoppedAt,
        #[DataCollectionOf(ExperimentStepData::class)]
        public array $trail,
    ) {}

    public static function fromModel(Experiment $experiment): self
    {
        return new self(
            id: $experiment->id,
            status: $experiment->status(),
            split: $experiment->split,
            startedAt: $experiment->started_at?->toIso8601String() ?? '',
            stoppedAt: $experiment->stopped_at?->toIso8601String(),
            trail: ExperimentStepData::trail($experiment),
        );
    }
}
