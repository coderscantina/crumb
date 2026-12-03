<?php

declare(strict_types=1);

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Why crumb published a project by itself, without anyone asking (0023, 0027). */
#[TypeScript]
enum SystemPublication: string
{
    /**
     * A new Global Vendor List: only the TCF part was compiled again, with
     * the runtime of the publication before it.
     */
    case VendorList = 'vendor-list';

    /**
     * A new Global Vendor List after the operator raised
     * CRUMB_TCF_CMP_VERSION: only the TCF part was compiled again, with the
     * installed runtime.
     */
    case CmpVersion = 'cmp-version';

    /**
     * The operator republished every TCF project (tcf:republish): only the
     * TCF part was compiled again, with the installed runtime.
     */
    case TcfRepublished = 'tcf-republished';

    /** An operator suspended TCF for the project or its team. */
    case TcfSuspended = 'tcf-suspended';

    /**
     * Patch versions of catalogue entries in a project with nothing else
     * waiting, with the runtime of the publication before it.
     */
    case CatalogPatch = 'catalog-patch';

    /**
     * The operator brought the installed runtime to live projects
     * (projects:republish): the publication before it, unchanged.
     */
    case RuntimeUpdate = 'runtime-update';
}
