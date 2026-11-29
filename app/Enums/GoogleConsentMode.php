<?php

declare(strict_types=1);

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** How a project runs Google Consent Mode (`$defs/Config.consentMode`, 0023). */
#[TypeScript]
enum GoogleConsentMode: string
{
    /** A Google tag runs only once it is allowed, like every service. */
    case Basic = 'basic';

    /** Google tags run from the start with their signals denied, and send cookieless pings until allowed. */
    case Advanced = 'advanced';
}
