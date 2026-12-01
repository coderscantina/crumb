<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A project compiled as the next publish would write it: the config the
 * preview hands the real runtime, the locale files, what blocks a publish,
 * and whether publishing now asks visitors again.
 *
 * `changes` is what the publish changes against the live version, empty for
 * a project never published. `unchanged` says there is nothing to publish:
 * the project compiles to what is live, or to what already waits for the
 * client. `pendingChanges` is the same list for the waiting request, null
 * when nothing waits.
 */
#[TypeScript]
final class PreviewData extends Data
{
    /**
     * @param  array<int, string>  $problems  translation keys
     * @param  array<int, PublishChangeData>  $changes
     * @param  array<int, PublishChangeData>|null  $pendingChanges
     */
    public function __construct(
        #[LiteralTypeScriptType('import("../../../packages/runtime/src/contract").Config')]
        public object $config,
        #[LiteralTypeScriptType('Record<string, import("../../../packages/runtime/src/contract").LocaleFile>')]
        public object $locales,
        public array $problems,
        public bool $asksAgain,
        public int $nextVersion,
        #[DataCollectionOf(PublishChangeData::class)]
        public array $changes = [],
        public bool $unchanged = false,
        #[DataCollectionOf(PublishChangeData::class)]
        public ?array $pendingChanges = null,
        public bool $pendingAsksAgain = false,
        /** The waiting request the pending fields describe: what an approval names. */
        public ?string $pendingId = null,
        /** The waiting request's config as it was compiled when it was made. */
        #[LiteralTypeScriptType('import("../../../packages/runtime/src/contract").Config | null')]
        public ?object $pendingConfig = null,
        #[LiteralTypeScriptType('Record<string, import("../../../packages/runtime/src/contract").LocaleFile> | null')]
        public ?object $pendingLocales = null,
    ) {}
}
