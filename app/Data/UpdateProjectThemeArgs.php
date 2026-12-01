<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\Validation\In;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The arguments `projects.updateTheme` takes. The guardrails in
 * App\Support\Theme run on top of these field rules.
 */
#[TypeScript]
final class UpdateProjectThemeArgs extends Data
{
    public function __construct(
        #[Ulid]
        public string $id,
        public int $version,
        #[In(['bar', 'box', 'modal', 'inline'])]
        public string $layout,
        public string $position,
        // Null or empty: the default look.
        public ?ThemeTokensData $tokens = null,
        #[Max(10000)]
        public ?string $css = null,
        // Null: no settings button.
        #[In(['bottom-left', 'bottom-right']), LiteralTypeScriptType("'bottom-left' | 'bottom-right' | null")]
        public ?string $settingsButton = null,
        public bool $languageSwitcher = false,
    ) {}

    /**
     * @return array{layout: string, position: string, tokens: array<string, string|array<string, string>>, css: string, settingsButton?: string, languageSwitcher?: true}
     */
    public function theme(): array
    {
        return [
            'layout' => $this->layout,
            'position' => $this->position,
            'tokens' => $this->tokens?->set() ?? [],
            'css' => trim($this->css ?? ''),
            ...($this->settingsButton !== null ? ['settingsButton' => $this->settingsButton] : []),
            ...($this->languageSwitcher ? ['languageSwitcher' => true] : []),
        ];
    }
}
