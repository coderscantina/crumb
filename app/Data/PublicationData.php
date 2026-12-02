<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\PublicationStatus;
use App\Enums\SystemPublication;
use App\Models\Publication;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One publish in a project's history, without the compiled files. Load
 * `requester` and `decider` before mapping. `system` is set when crumb
 * published by itself, without a requester; `updates` names what a catalogue
 * patch updated, service name => version. `askAgainReason` is set when the
 * requester asked every visitor again by hand (0028).
 */
#[TypeScript]
final class PublicationData extends Data
{
    /**
     * @param  array<string, string>  $updates
     */
    public function __construct(
        public string $id,
        public PublicationStatus $status,
        public ?int $configVersion,
        public ?int $scopeVersion,
        public ?string $requestedBy,
        public ?SystemPublication $system,
        public array $updates,
        public ?string $decidedBy,
        public ?string $decidedAt,
        public ?string $declineReason,
        public ?string $askAgainReason,
        public ?string $publishedAt,
        public string $createdAt,
    ) {}

    public static function fromModel(Publication $publication): self
    {
        return new self(
            id: $publication->id,
            status: $publication->status,
            configVersion: $publication->config_version,
            scopeVersion: $publication->scope_version,
            requestedBy: $publication->requester?->name,
            system: $publication->system,
            updates: $publication->system === SystemPublication::CatalogPatch ? $publication->catalogUpdates() : [],
            decidedBy: $publication->decider?->name,
            decidedAt: $publication->decided_at?->toIso8601String(),
            declineReason: $publication->decline_reason,
            askAgainReason: $publication->ask_again_reason,
            publishedAt: $publication->published_at?->toIso8601String(),
            createdAt: $publication->created_at?->toIso8601String() ?? '',
        );
    }
}
