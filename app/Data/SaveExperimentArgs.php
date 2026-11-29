<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\Validation\Between;
use Spatie\LaravelData\Attributes\Validation\In;
use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The arguments `experiments.save` takes: variant b of a project's banner and
 * the share of new visitors who see it. `texts` holds first-layer overrides
 * per locale; a text left out or empty is the main banner's. The theme
 * guardrails in App\Support\Theme run on top of these field rules.
 */
#[TypeScript]
final class SaveExperimentArgs extends Data
{
    /**
     * @param  array<string, array<string, string|null>>  $texts
     */
    public function __construct(
        #[Ulid]
        public string $projectId,
        #[Between(10, 90)]
        public int $split,
        #[In(['bar', 'box', 'modal', 'inline'])]
        public string $layout,
        public string $position,
        #[LiteralTypeScriptType('Record<string, Record<string, string | null>>')]
        public array $texts,
        public ?ThemeTokensData $tokens = null,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'texts' => ['present', 'array', 'max:24'],
            'texts.*' => ['array', 'max:10'],
            'texts.*.*' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array{layout: string, position: string, tokens: array<string, string>}
     */
    public function theme(): array
    {
        return ['layout' => $this->layout, 'position' => $this->position, 'tokens' => $this->tokens?->set() ?? []];
    }
}
