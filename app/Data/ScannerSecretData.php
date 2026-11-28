<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The answer to creating a scanner installation: the three values the
 * worker runs with, the only time the token and the secret leave the
 * server. It is a mutation result, so only the caller gets it.
 */
#[TypeScript]
final class ScannerSecretData extends Data
{
    public function __construct(
        public ScannerInstallationData $installation,
        /** CRUMB_URL */
        public string $url,
        /** CRUMB_SCANNER_TOKEN */
        public string $token,
        /** CRUMB_SCANNER_SECRET */
        public string $secret,
    ) {}
}
