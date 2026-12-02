<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The banner theme (`$defs/Theme`) and the guardrails the editor enforces
 * (docs/design.md): text contrast of at least 4.5:1 for every colour pair the
 * banner draws text with, opaque text colours, and custom CSS that loads
 * nothing and animates nothing. The runtime keeps the rest: equal Reject all
 * and Accept all, visible focus, no motion under prefers-reduced-motion.
 */
final class Theme
{
    /** Layout => the positions it allows. */
    public const array POSITIONS = [
        'bar' => ['bottom', 'top'],
        'box' => ['bottom-right', 'bottom-left', 'top-right', 'top-left', 'center'],
        'modal' => ['center'],
        'inline' => ['center'],
    ];

    public const array COLORS = ['background', 'text', 'primary', 'secondary', 'border'];

    /** Where the settings button sits, or `link` for a site that links to the settings itself. */
    public const array TRIGGERS = ['bottom-left', 'bottom-right', 'edge-left', 'edge-right', 'link'];

    /** What the settings button shows. The crumb mark is the runtime's default, so it is not stored. */
    public const array ICONS = ['crumb', 'cookie'];

    /** The largest settings button margins in px: from the side, from the bottom. */
    public const array MAX_MARGIN = [200, 600];

    public const array TOKENS = ['background', 'text', 'primary', 'secondary', 'border', 'font', 'radius', 'spacing', 'shadow', 'buttons', 'dark'];

    public const float MIN_CONTRAST = 4.5;

    /** What the TCF controls catalogue asks of the primary buttons (CC pol 11). */
    public const float TCF_BUTTON_CONTRAST = 5.0;

    /**
     * The CSS functions custom CSS may call. Anything else is refused, because
     * several functions besides url() fetch a resource: image-set(), image(),
     * cross-fade() and src() among them, and browsers keep adding more.
     */
    private const array CSS_FUNCTIONS = [
        'rgb', 'rgba', 'hsl', 'hsla', 'hwb', 'lab', 'lch', 'oklab', 'oklch', 'color', 'color-mix', 'light-dark',
        'calc', 'min', 'max', 'clamp', 'var', 'env',
        'linear-gradient', 'radial-gradient', 'conic-gradient',
        'repeating-linear-gradient', 'repeating-radial-gradient', 'repeating-conic-gradient',
        'translate', 'translatex', 'translatey', 'rotate', 'scale', 'scalex', 'scaley', 'skew', 'skewx', 'skewy', 'matrix',
        'blur', 'brightness', 'contrast', 'drop-shadow', 'grayscale', 'hue-rotate', 'invert', 'opacity', 'saturate', 'sepia',
        'cubic-bezier', 'steps', 'minmax', 'repeat', 'fit-content', 'counter', 'counters',
        'not', 'is', 'where', 'has', 'nth-child', 'nth-last-child', 'nth-of-type', 'nth-last-of-type', 'lang', 'dir', 'host', 'part',
    ];

    /** The runtime's light defaults (packages/runtime/src/ui/tokens.css). */
    private const string DEFAULT_BACKGROUND = '#ffffff';

    private const string DEFAULT_TEXT = '#17171a';

    /** The runtime's dark defaults, which a project with dark colours keeps. */
    private const string DARK_BACKGROUND = '#1b1b1f';

    private const string DARK_TEXT = '#f2f2f4';

    /**
     * The tokens that are set, without empty ones. `dark` only when it holds a
     * colour, its keys sorted.
     *
     * @param  array{tokens?: array<string, mixed>}  $theme
     * @return array<string, string|array<string, string>>
     */
    public static function tokens(array $theme): array
    {
        $set = fn (array $values): array => array_filter($values, fn (mixed $value): bool => is_string($value) && $value !== '');
        $tokens = $theme['tokens'] ?? [];
        $dark = $set(is_array($tokens['dark'] ?? null) ? $tokens['dark'] : []);
        ksort($dark);

        return [...$set($tokens), ...($dark === [] ? [] : ['dark' => $dark])];
    }

    /**
     * The settings button as the published config carries it: where it sits
     * and its margins, or nothing when the site links to the settings itself
     * or has no way back to them.
     *
     * @param  array{settingsButton?: string, settingsButtonMargin?: array{int, int}, settingsButtonIcon?: string}  $theme
     * @return array{settingsButton?: string, settingsButtonMargin?: array{int, int}, settingsButtonIcon?: string}
     */
    public static function trigger(array $theme): array
    {
        $button = $theme['settingsButton'] ?? null;
        if ($button === null || $button === 'link') {
            return [];
        }

        return ['settingsButton' => $button, ...array_intersect_key($theme, ['settingsButtonMargin' => true, 'settingsButtonIcon' => true])];
    }

    /**
     * The trigger as published. Without a pick a TCF project's button shows a
     * cookie, also when the theme has none and the runtime puts it bottom left
     * (docs/tcf.md, C14). The crumb mark is the schema's default, so it is left out.
     *
     * @param  array{settingsButton?: string, settingsButtonMargin?: array{int, int}, settingsButtonIcon?: string}  $theme
     * @return array{settingsButton?: string, settingsButtonMargin?: array{int, int}, settingsButtonIcon?: string}
     */
    public static function publishedTrigger(array $theme, bool $tcf): array
    {
        $trigger = self::trigger($theme);
        $icon = $trigger['settingsButtonIcon'] ?? ($tcf ? 'cookie' : 'crumb');
        unset($trigger['settingsButtonIcon']);

        return [...$trigger, ...($icon !== 'crumb' ? ['settingsButtonIcon' => $icon] : [])];
    }

    /**
     * What breaks the guardrails, by field, as translation keys with their
     * replacements. Empty when the theme may be saved.
     *
     * @param  array{layout: string, position: string, tokens: array<string, string|array<string, string>>, css: string, settingsButton?: string, settingsButtonMargin?: array{int, int}, settingsButtonIcon?: string, languageSwitcher?: true, serviceSwitches?: false}  $theme
     * @return array<string, string>
     */
    public static function violations(array $theme): array
    {
        $errors = [];
        $tokens = self::tokens($theme);
        /** @var array<string, string> $light */
        $light = array_intersect_key($tokens, array_flip(self::COLORS));
        /** @var array<string, string> $dark */
        $dark = $tokens['dark'] ?? [];

        if (! in_array($theme['position'], self::POSITIONS[$theme['layout']] ?? [], true)) {
            $errors['position'] = __('projects.theme.position');
        }

        foreach (['tokens' => $light, 'tokens.dark' => $dark] as $prefix => $colors) {
            foreach (['background', 'text', 'primary', 'secondary'] as $name) {
                if (isset($colors[$name]) && ! self::opaque($colors[$name])) {
                    $errors["{$prefix}.{$name}"] = __('projects.theme.opaque');
                }
            }
        }

        // Without colour tokens the banner uses the runtime's own palette,
        // light or dark with the visitor's system, which passes both ways.
        // Dark colours apply over the light ones and the dark defaults.
        if ($errors === [] && $light !== []) {
            $errors = self::contrastErrors('tokens', $light, self::DEFAULT_BACKGROUND, self::DEFAULT_TEXT);
        }
        if ($errors === [] && $dark !== []) {
            $errors = self::contrastErrors('tokens.dark', [...$light, ...$dark], self::DARK_BACKGROUND, self::DARK_TEXT);
        }

        $css = strtolower($theme['css']);
        foreach (['url(', '@import', '@font-face', 'expression(', 'javascript:', '<', '\\'] as $loads) {
            if (str_contains($css, $loads)) {
                $errors['css'] = __('projects.theme.cssLoads', ['found' => $loads]);
                break;
            }
        }

        // Escapes are refused above, so a function token is always spelled out.
        preg_match_all('/([a-z0-9_-]+)\(/', $css, $calls);
        $unknown = array_diff(array_unique($calls[1]), self::CSS_FUNCTIONS);
        if (! isset($errors['css']) && $unknown !== []) {
            $errors['css'] = __('projects.theme.cssLoads', ['found' => reset($unknown).'(']);
        }

        if (! isset($errors['css']) && preg_match('/@keyframes|animation|transition/', $css) === 1) {
            $errors['css'] = __('projects.theme.cssMotion');
        }

        return $errors;
    }

    /**
     * The contrast of the two main buttons, light and dark, whichever is
     * lower: their labels on the primary colour, or, outlined, the primary
     * colour on the background. The runtime's own palette when no colour is set.
     *
     * @param  array{tokens?: array<string, mixed>}  $theme
     */
    public static function buttonContrast(array $theme): float
    {
        $tokens = self::tokens($theme);
        /** @var array<string, string> $light */
        $light = array_intersect_key($tokens, array_flip(self::COLORS));
        /** @var array<string, string> $dark */
        $dark = $tokens['dark'] ?? [];
        $ratio = fn (array $colors, string $background, string $text): float => self::contrast($colors['primary'] ?? $colors['text'] ?? $text, $colors['background'] ?? $background);

        return min(
            $ratio($light, self::DEFAULT_BACKGROUND, self::DEFAULT_TEXT),
            // Light colours without dark ones are drawn in both modes.
            $dark === [] && $light !== [] ? INF : $ratio([...$light, ...$dark], self::DARK_BACKGROUND, self::DARK_TEXT),
        );
    }

    /**
     * Every colour pair the banner draws text with that falls below 4.5:1.
     *
     * @param  array<string, string>  $colors
     * @return array<string, string>
     */
    private static function contrastErrors(string $prefix, array $colors, string $defaultBackground, string $defaultText): array
    {
        $background = $colors['background'] ?? $defaultBackground;
        $text = $colors['text'] ?? $defaultText;
        $pairs = [
            // Body text is drawn in a muted mix of text and background
            // (66% text), which is the weaker of the two.
            'text' => [self::mix($text, $background, 0.66), $background],
            'secondary' => [$colors['secondary'] ?? self::mix($text, $background, 0.82), $background],
            // Both main buttons: background-coloured labels on primary, or,
            // outlined, primary labels and borders on the background.
            'primary' => [$colors['primary'] ?? $text, $background],
        ];
        $errors = [];

        foreach ($pairs as $field => [$foreground, $behind]) {
            $ratio = self::contrast($foreground, $behind);

            if ($ratio < self::MIN_CONTRAST) {
                $errors["{$prefix}.{$field}"] = __('projects.theme.contrast', ['ratio' => number_format($ratio, 1)]);
            }
        }

        return $errors;
    }

    /** WCAG 2.2 contrast ratio of two opaque hex colours. */
    public static function contrast(string $a, string $b): float
    {
        [$lighter, $darker] = [max(self::luminance($a), self::luminance($b)), min(self::luminance($a), self::luminance($b))];

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    private static function opaque(string $color): bool
    {
        return strlen($color) !== 9 || str_ends_with($color, 'ff');
    }

    private static function luminance(string $color): float
    {
        $channel = static function (int $value): float {
            $srgb = $value / 255;

            return $srgb <= 0.04045 ? $srgb / 12.92 : (($srgb + 0.055) / 1.055) ** 2.4;
        };

        [$r, $g, $b] = self::rgb($color);

        return 0.2126 * $channel($r) + 0.7152 * $channel($g) + 0.0722 * $channel($b);
    }

    /**
     * `color-mix(in srgb, a share, b)`, as the runtime derives secondary.
     */
    private static function mix(string $a, string $b, float $share): string
    {
        $mixed = array_map(
            static fn (int $x, int $y): string => str_pad(dechex((int) round($x * $share + $y * (1 - $share))), 2, '0', STR_PAD_LEFT),
            self::rgb($a),
            self::rgb($b),
        );

        return '#'.implode('', $mixed);
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private static function rgb(string $color): array
    {
        $hex = ltrim($color, '#');

        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        return [(int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2))];
    }
}
