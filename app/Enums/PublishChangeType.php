<?php

declare(strict_types=1);

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One kind of difference between two publishes, as a visitor would meet it. */
#[TypeScript]
enum PublishChangeType: string
{
    case ServiceAdded = 'service-added';
    case ServiceRemoved = 'service-removed';
    /** Another category: `from` and `to` are category keys. */
    case ServiceMoved = 'service-moved';
    /** Its cookies, hosts, signals, vendor or privacy policy link. */
    case ServiceChanged = 'service-changed';
    /** Changed by an update to a newer version of its catalogue entry: `to` is the version. */
    case ServiceUpdated = 'service-updated';
    case CategoryAdded = 'category-added';
    case CategoryRemoved = 'category-removed';
    /** Whether it is preselected where opt-out applies. */
    case CategoryPreselected = 'category-preselected';
    /** crumb starts loading a service's tag. */
    case ScriptAdded = 'script-added';
    case ScriptRemoved = 'script-removed';
    case ScriptChanged = 'script-changed';
    /** `key` is the locale, `count` the texts that read differently. */
    case Texts = 'texts';
    case LocaleAdded = 'locale-added';
    case LocaleRemoved = 'locale-removed';
    case DefaultLocale = 'default-locale';
    /** The privacy policy, imprint or group of sites link. */
    case Links = 'links';
    case Layout = 'layout';
    case Position = 'position';
    /** Colours, button style, shape or custom CSS. */
    case Look = 'look';
    /** Where the settings button sits: `to`, or null when it is removed. */
    case SettingsButton = 'settings-button';
    /** The settings button's margins: `to` as "side,bottom" or null for the default, `key` where it sits. */
    case SettingsButtonMargin = 'settings-button-margin';
    /** What the settings button shows: `to` is `crumb` or `cookie`. */
    case SettingsButtonIcon = 'settings-button-icon';
    /** The language switcher: `to` is `on`, or null when it is removed. */
    case LanguageSwitcher = 'language-switcher';
    /** A switch per service in the settings layer: `to` is `on`, or null when visitors choose by category only. */
    case ServiceSwitches = 'service-switches';
    /** The domain whose subdomains share one consent: `to`, or null when sharing stops (0021). */
    case SharedConsent = 'shared-consent';
    case PolicyDefault = 'policy-default';
    /** `count` regions whose mode differs. */
    case PolicyRegions = 'policy-regions';
    case PolicyReask = 'policy-reask';
    /** Days after an accept before the banner asks again: `from` and `to`. */
    case PolicyReaskAccept = 'policy-reask-accept';
    /** Google Consent Mode, `basic` or `advanced`: `from` and `to`. */
    case ConsentMode = 'consent-mode';
    case TcfOn = 'tcf-on';
    case TcfOff = 'tcf-off';
    /** `count` vendors added or removed. */
    case TcfVendors = 'tcf-vendors';
    /** `count` of Google's ad tech providers added or removed. */
    case TcfAtps = 'tcf-atps';
    /** The purposes flexible vendors must ask consent for: `from` and `to`, comma separated. */
    case TcfRestrictions = 'tcf-restrictions';
    /** A banner experiment starts showing variant b to `count` percent of new visitors (0024). */
    case ExperimentStarted = 'experiment-started';
    /** A banner experiment ends; everyone sees the main banner. */
    case ExperimentStopped = 'experiment-stopped';
}
