<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\AuditEntry;
use App\Models\Experiment;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One step of an experiment's trail: who started, stopped or applied it,
 * and when, read from its audit entries. A null actor is the system or a
 * deleted account. Applying a running experiment stops it in the same
 * write; that counts as applied only.
 */
#[TypeScript]
final class ExperimentStepData extends Data
{
    /** The columns whose first value marks a step, in the order they happen. */
    private const array STEPS = ['started_at' => 'started', 'stopped_at' => 'stopped', 'applied_at' => 'applied'];

    public function __construct(
        /** `started`, `stopped` or `applied`. */
        public string $step,
        public ?string $actorName,
        public string $at,
    ) {}

    /**
     * Oldest first. Loads the experiment's audit entries with their actors
     * unless they are loaded already.
     *
     * @return array<int, self>
     */
    public static function trail(Experiment $experiment): array
    {
        $experiment->loadMissing('auditEntries.actor');

        return $experiment->auditEntries
            ->sortBy('id')
            ->flatMap(function (AuditEntry $entry): array {
                $steps = array_values(array_filter(
                    self::STEPS,
                    fn (string $column): bool => ($entry->changes[$column]['before'] ?? null) === null && ($entry->changes[$column]['after'] ?? null) !== null,
                    ARRAY_FILTER_USE_KEY,
                ));
                if (in_array('applied', $steps, true)) {
                    $steps = ['applied'];
                }

                return array_map(fn (string $step): self => new self($step, $entry->actor?->name, $entry->created_at->toIso8601String()), $steps);
            })
            ->values()
            ->all();
    }
}
