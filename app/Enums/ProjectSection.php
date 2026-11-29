<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * A part of a project's settings that can be copied from another project.
 * Services and TCF live in their own tables; the other sections are
 * columns of `projects`. Links are client-specific, so they are copied only
 * when someone asks for them.
 */
enum ProjectSection: string
{
    /** Categories, custom ones included, and the services in them. */
    case Services = 'services';

    /** Banner text overrides per locale. */
    case Texts = 'texts';

    case Theme = 'theme';

    /** Default mode, modes per region, the re-ask wait and the consent lifetime. */
    case Policy = 'policy';

    case Tcf = 'tcf';

    /** The available locales and the default one. */
    case Locales = 'locales';

    /** Privacy policy and imprint URLs. */
    case Links = 'links';

    /**
     * Project columns that identify the site and its client, never copied.
     * The cookie domain and the link handoff name the site's own domains.
     * Any other fillable column no section names is a setting and travels
     * with every copy, so a new project setting is copied without touching
     * this file.
     */
    public const array IDENTITY = ['client_id', 'name', 'domains', 'cookie_domain', 'link_handoff'];

    /**
     * The `projects` columns this section owns.
     *
     * @return array<int, string>
     */
    public function columns(): array
    {
        return match ($this) {
            self::Texts => ['texts'],
            self::Theme => ['theme'],
            self::Policy => ['policy_default', 'policy_regions', 'reask_after_reject_days', 'consent_lifetime_days'],
            self::Locales => ['locales', 'default_locale'],
            self::Links => ['privacy_policy_url', 'imprint_url'],
            self::Services, self::Tcf => [],
        };
    }

    /**
     * Every section but links: what "start from" copies by default.
     *
     * @return array<int, self>
     */
    public static function shared(): array
    {
        return array_filter(self::cases(), fn (self $section) => $section !== self::Links);
    }
}
