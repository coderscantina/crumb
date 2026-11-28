<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\InstallCheck;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The last install check. `domains` maps each domain to `found` (its home
 * page loads the pointer), `missing` or `unreachable`.
 */
#[TypeScript]
final class InstallCheckData extends Data
{
    /**
     * @param  array<int, array{domain: string, status: string}>  $domains
     */
    public function __construct(
        public array $domains,
        public string $checkedAt,
    ) {}

    public static function fromModel(InstallCheck $check): self
    {
        return new self($check->results, $check->checked_at->toIso8601String());
    }
}
