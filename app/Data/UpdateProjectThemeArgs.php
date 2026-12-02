<?php

declare(strict_types=1);

namespace App\Data;

use App\Support\Theme;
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
        // The privacy trigger: a settings button where it sits, `link` when the
        // site links to the settings itself, null for none (Theme::trigger()).
        #[In(Theme::TRIGGERS), LiteralTypeScriptType("'bottom-left' | 'bottom-right' | 'edge-left' | 'edge-right' | 'link' | null")]
        public ?string $settingsButton = null,
        // The button's distance in px from the side and the bottom; null for the default.
        /** @var array{int, int}|null */
        #[LiteralTypeScriptType('[number, number] | null')]
        public ?array $settingsButtonMargin = null,
        // What the button shows; null for the default, a cookie with TCF and the crumb mark without.
        #[In(Theme::ICONS), LiteralTypeScriptType("'crumb' | 'cookie' | null")]
        public ?string $settingsButtonIcon = null,
        public bool $languageSwitcher = false,
        // A switch per service in the settings layer (0028).
        public bool $serviceSwitches = true,
    ) {}

    /**
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return [
            'settingsButtonMargin' => ['nullable', 'list', 'size:2'],
            'settingsButtonMargin.0' => ['integer', 'between:0,'.Theme::MAX_MARGIN[0]],
            'settingsButtonMargin.1' => ['integer', 'between:0,'.Theme::MAX_MARGIN[1]],
        ];
    }

    /**
     * The theme as stored. Margins and icon only with a button to place.
     *
     * @return array{layout: string, position: string, tokens: array<string, string|array<string, string>>, css: string, settingsButton?: string, settingsButtonMargin?: array{int, int}, settingsButtonIcon?: string, languageSwitcher?: true, serviceSwitches?: false}
     */
    public function theme(): array
    {
        $button = $this->settingsButton !== null && $this->settingsButton !== 'link';

        return [
            'layout' => $this->layout,
            'position' => $this->position,
            'tokens' => $this->tokens?->set() ?? [],
            'css' => trim($this->css ?? ''),
            ...($this->settingsButton !== null ? ['settingsButton' => $this->settingsButton] : []),
            ...($button && $this->settingsButtonMargin !== null ? ['settingsButtonMargin' => array_map(intval(...), $this->settingsButtonMargin)] : []),
            ...($button && $this->settingsButtonIcon !== null ? ['settingsButtonIcon' => $this->settingsButtonIcon] : []),
            ...($this->languageSwitcher ? ['languageSwitcher' => true] : []),
            ...($this->serviceSwitches ? [] : ['serviceSwitches' => false]),
        ];
    }
}
