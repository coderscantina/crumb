<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ScanDriver;
use App\Enums\ScanStatus;
use App\Models\Scan;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One scan in a project's history. Load `requester` before mapping.
 */
#[TypeScript]
final class ScanData extends Data
{
    /**
     * @param  array<int, array{url: string|null, pass: string|null, message: string}>  $errors
     */
    public function __construct(
        public string $id,
        public ScanStatus $status,
        public ScanDriver $driver,
        public string $trigger,
        public int $pages,
        public int $violations,
        public array $errors,
        public ?string $requestedBy,
        public ?string $finishedAt,
        public string $createdAt,
    ) {}

    public static function fromModel(Scan $scan): self
    {
        return new self(
            id: $scan->id,
            status: $scan->status,
            driver: $scan->driver,
            trigger: $scan->trigger,
            pages: count($scan->pages),
            violations: $scan->violations,
            errors: $scan->errors,
            requestedBy: $scan->requester?->name,
            finishedAt: $scan->finished_at?->toIso8601String(),
            createdAt: $scan->created_at?->toIso8601String() ?? '',
        );
    }
}
