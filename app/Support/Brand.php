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

    private static function make(string $name, ?string $logoUrl, ?string $accent, ?string $supportEmail, ?string $supportUrl, bool $whiteLabel): BrandData
    {
        return new BrandData(
            name: $name,
            logoUrl: $logoUrl,
            accent: $accent,
            accentForeground: $accent === null ? null : self::onAccent($accent),
            supportEmail: $supportEmail,
            supportUrl: $supportUrl,
            whiteLabel: $whiteLabel,
        );
    }
}
