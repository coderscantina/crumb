<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\ScannerInstallation;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A scanner worker allowed to pull jobs, without its token or secret. */
#[TypeScript]
final class ScannerInstallationData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public string $createdAt,
        /** The worker's last poll or result. */
        public ?string $lastSeenAt,
    ) {}

    public static function fromModel(ScannerInstallation $installation): self
    {
        return new self(
            id: $installation->id,
            name: $installation->name,
            createdAt: $installation->created_at?->toIso8601String() ?? '',
            lastSeenAt: $installation->last_seen_at?->toIso8601String(),
        );
    }
}
