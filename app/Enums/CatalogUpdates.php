<?php

declare(strict_types=1);

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** How a service from the catalogue takes a newer version of its entry (ServiceCatalog). */
#[TypeScript]
enum CatalogUpdates: string
{
    /** crumb applies minor and patch versions to the draft; a major one waits for a person. */
    case Auto = 'auto';

    /** Every version waits for a person. */
    case Manual = 'manual';
}
