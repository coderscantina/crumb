<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\PublishChangeType;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One thing a publish changes for visitors. `key` is the service, category
 * or locale it is about and `name` what visitors read for it in the default
 * language; `from` and `to` hold the old and new value where the change has
 * one, `count` how many texts, regions or vendors differ. `asksAgain` marks
 * the changes that make the banner ask visitors who already chose.
 * `diffs` holds the old and new text of a texts change and the old and new
 * destination of a links change.
 */
#[TypeScript]
final class PublishChangeData extends Data
{
    /**
     * @param  array<int, PublishDiffData>  $diffs
     */
    public function __construct(
        public PublishChangeType $type,
        public ?string $key = null,
        public ?string $name = null,
        public ?string $from = null,
        public ?string $to = null,
        public ?int $count = null,
        public bool $asksAgain = false,
        #[DataCollectionOf(PublishDiffData::class)]
        public array $diffs = [],
    ) {}
}
