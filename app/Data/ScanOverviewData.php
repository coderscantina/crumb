<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ScanDriver;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A project's scanning: how it is scanned and its latest scans, newest first.
 * `startUrls` is what is set, empty for the default of one home page per
 * domain, which `defaultStartUrls` spells out. `basicAuthUsername` is set
 * when a test environment stores basic auth credentials; the password never
 * leaves the server.
 */
#[TypeScript]
final class ScanOverviewData extends Data
{
    /**
     * @param  array<int, string>  $startUrls
     * @param  array<int, string>  $defaultStartUrls
     * @param  array<int, ScanData>  $scans
     */
    public function __construct(
        public ScanDriver $driver,
        public bool $weekly,
        public array $startUrls,
        public array $defaultStartUrls,
        public array $scans,
        public ?string $basicAuthUsername = null,
    ) {}
}
