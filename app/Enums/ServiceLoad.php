<?php

declare(strict_types=1);

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** When a service runs (`$defs/Service.load`, 0023). */
#[TypeScript]
enum ServiceLoad: string
{
    /** Once its category is accepted. */
    case Category = 'category';

    /** After any choice, governed by TCF, so an ad tag can serve limited ads after a reject. */
    case Tcf = 'tcf';
}
