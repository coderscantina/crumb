<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One text or link of a change, before and after. `key` is the text's path
 * in the locale file (`banner.title`, `categories.analytics.name`) or the
 * link (`privacyPolicy`, `imprint`); `name` is the category or service a
 * text belongs to, as visitors read it. `from` or `to` is null when the
 * text or link is new or gone.
 */
#[TypeScript]
final class PublishDiffData extends Data
{
    public function __construct(
        public string $key,
        public ?string $from,
        public ?string $to,
        public ?string $name = null,
    ) {}
}
