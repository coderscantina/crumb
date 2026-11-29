<?php

declare(strict_types=1);

namespace App\Data;

use App\Rules\BoundedString;
use Spatie\LaravelData\Attributes\Validation\Rule;
use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The arguments `tcfSuspensions.create` takes: a project, or a team for
 * every project of it, and why.
 */
#[TypeScript]
final class CreateTcfSuspensionArgs extends Data
{
    public function __construct(
        #[Ulid]
        public ?string $projectId,
        #[Ulid]
        public ?string $teamId,
        #[Rule(new BoundedString(1, 2000))]
        public string $reason,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'projectId' => ['nullable', 'required_without:teamId', 'prohibits:teamId'],
            'teamId' => ['nullable', 'required_without:projectId'],
        ];
    }
}
