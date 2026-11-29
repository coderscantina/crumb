<?php

declare(strict_types=1);

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Why crumb published a project by itself, without anyone asking (0023). */
#[TypeScript]
enum SystemPublication: string
{
    /** A new Global Vendor List: only the TCF part was compiled again. */
    case VendorList = 'vendor-list';

    /** An operator suspended TCF for the project or its team. */
    case TcfSuspended = 'tcf-suspended';
}
