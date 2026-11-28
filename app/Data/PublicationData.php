<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\PublicationStatus;
use App\Models\Publication;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One publish in a project's history, without the compiled files. Load
 * `requester` and `decider` before mapping.
 */
#[TypeScript]
final class PublicationData extends Data
{
    public function __construct(
        public string $id,
        public PublicationStatus $status,
        public ?int $configVersion,
        public ?int $scopeVersion,
        public ?string $requestedBy,
        public ?string $decidedBy,
        public ?string $decidedAt,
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
            decidedBy: $publication->decider?->name,
            decidedAt: $publication->decided_at?->toIso8601String(),
            publishedAt: $publication->published_at?->toIso8601String(),
            createdAt: $publication->created_at?->toIso8601String() ?? '',
        );
    }
}
