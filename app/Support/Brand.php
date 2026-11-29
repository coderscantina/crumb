<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\BrandData;
use App\Models\Branding;
use App\Models\User;
use Illuminate\Support\Facades\URL;

/**
 * Who the admin and its mails speak as: the install brand (config
 * crumb.brand) with a team's branding laid over it field by field.
 */
final class Brand
{
    /** The foregrounds the theme tokens put on the accent. */
    public const string ON_ACCENT_LIGHT = '#ffffff';

    public const string ON_ACCENT_DARK = '#0b0b0d';

    public const string ACCENT_PATTERN = '/^#[0-9a-f]{6}$/i';

    /** The canvas behind accent text: `--card` in light mode, `--surface` (gray-925) in dark mode. */
    private const string LIGHT_SURFACE = '#ffffff';

    private const string DARK_SURFACE = '#131316';

    /** Accent text and focus rings must stand out from the canvas, the WCAG bar for large text and UI parts. */
    private const float SURFACE_CONTRAST = 3.0;

    public static function install(): BrandData
    {
        $logo = config('crumb.brand.logo_url');
        $accent = strtolower((string) config('crumb.brand.accent'));
        $name = (string) config('crumb.brand.name');

        return self::make(
            name: $name === '' ? 'crumb' : $name,
            logoUrl: is_string($logo) && preg_match('#^https?://#', $logo) === 1 ? $logo : null,
            accent: self::usableAccent($accent) ? $accent : null,
            supportEmail: null,
            supportUrl: null,
            whiteLabel: $name !== 'crumb' || is_string($logo) && $logo !== '',
        );
    }

    public static function forTeam(?string $teamId): BrandData
    {
        $install = self::install();
        $branding = $teamId === null ? null : Branding::query()->withoutTeamScope()->where('team_id', $teamId)->first();

        if ($branding === null) {
            return $install;
        }

        return self::make(
            name: $branding->name ?? $install->name,
            logoUrl: self::logoUrl($branding) ?? $install->logoUrl,
            accent: $branding->accent ?? $install->accent,
            supportEmail: $branding->support_email,
            supportUrl: $branding->support_url,
            whiteLabel: $install->whiteLabel || $branding->name !== null || $branding->logo_attachment_id !== null,
        );
    }

    /** The brand of the team a person opens the app in. */
    public static function forUser(User $user): BrandData
    {
        return self::forTeam($user->currentTeamId());
    }

    /**
     * A signed URL, so a mail client can load it without a session. The
     * attachment id changes with every upload, so the URL never goes stale.
     */
    public static function logoUrl(Branding $branding): ?string
    {
        return $branding->logo_attachment_id === null
            ? null
            : URL::signedRoute('api.brandings.logo.show', ['logo' => $branding->logo_attachment_id]);
    }

    /** Text on the accent must reach 4.5:1 with one of the two foregrounds. */
    public static function usableAccent(string $accent): bool
    {
        return self::onAccent($accent) !== null;
    }

    /** The foreground that reads best on the accent, or null when neither reaches 4.5:1. */
    public static function onAccent(string $accent): ?string
    {
        if (preg_match(self::ACCENT_PATTERN, $accent) !== 1) {
            return null;
        }

        $accent = strtolower($accent);
        $light = Theme::contrast($accent, self::ON_ACCENT_LIGHT);
        $dark = Theme::contrast($accent, self::ON_ACCENT_DARK);

        if (max($light, $dark) < Theme::MIN_CONTRAST) {
            return null;
        }

        return $light >= $dark ? self::ON_ACCENT_LIGHT : self::ON_ACCENT_DARK;
    }

    /**
     * The accent as shown on one mode's canvas: the brand colour itself when it
     * stands out at 3:1, else the first step towards white (dark mode) or black
     * (light mode) that does and still carries text at 4.5:1. A navy brand gets
     * a lighter navy in dark mode instead of being refused.
     */
    public static function onSurface(string $accent, bool $dark): string
    {
        [$surface, $towards] = $dark ? [self::DARK_SURFACE, '#ffffff'] : [self::LIGHT_SURFACE, '#000000'];

        for ($step = 0; $step <= 20; $step++) {
            $candidate = self::mix($accent, $towards, 1 - $step / 20);

            if (Theme::contrast($candidate, $surface) >= self::SURFACE_CONTRAST && self::usableAccent($candidate)) {
                return $candidate;
            }
        }

        return $accent;
    }

    private static function make(string $name, ?string $logoUrl, ?string $accent, ?string $supportEmail, ?string $supportUrl, bool $whiteLabel): BrandData
    {
        $light = $accent === null ? null : self::onSurface($accent, dark: false);
        $dark = $accent === null ? null : self::onSurface($accent, dark: true);

        return new BrandData(
            name: $name,
            logoUrl: $logoUrl,
            accent: $light,
            accentForeground: $light === null ? null : self::onAccent($light),
            accentDark: $dark,
            accentDarkForeground: $dark === null ? null : self::onAccent($dark),
            supportEmail: $supportEmail,
            supportUrl: $supportUrl,
            whiteLabel: $whiteLabel,
        );
    }

    /** `$share` of `$a` mixed with `$b` in sRGB, as `#rrggbb`. */
    private static function mix(string $a, string $b, float $share): string
    {
        $channels = static fn (string $hex): array => array_map(hexdec(...), str_split(ltrim($hex, '#'), 2));

        return '#'.implode('', array_map(
            static fn (int|float $x, int|float $y): string => str_pad(dechex((int) round($x * $share + $y * (1 - $share))), 2, '0', STR_PAD_LEFT),
            $channels($a),
            $channels($b),
        ));
    }
}
