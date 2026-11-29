<?php

declare(strict_types=1);

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What a new project can take over from another project of the same client. */
#[TypeScript]
enum ProjectCopyGroup: string
{
    /** Layout, position, colours, shape and custom CSS. */
    case Theme = 'theme';
    /** The categories and the services the site marks itself. */
    case Services = 'services';
    /** Managed scripts with the services they run with. */
    case Scripts = 'scripts';
    /** Opt-in or opt-out, the region rules, both re-ask waits and Google Consent Mode. */
    case Policy = 'policy';
    /** The text overrides, for the categories and services the new project has. */
    case Texts = 'texts';
    /** The banner's languages and its default language. */
    case Locales = 'locales';
    /** The privacy policy and imprint links. Off unless picked: they are usually the site's own. */
    case Links = 'links';
    /** The TCF settings, without the confirmation that every page links to the settings. */
    case Tcf = 'tcf';
}
