<?php

declare(strict_types=1);

namespace App\Actions\Tcf;

/**
 * A project's TCF part, compiled: `$defs/TcfConfig`, `$defs/TcfTexts` per
 * locale, the vendors that made it into the config, and the scope entry
 * that asks visitors again when vendors or ad tech providers are added,
 * the restrictions change or the policy changes.
 */
final readonly class CompiledTcf
{
    /**
     * @param  array{cmpId: int, cmpVersion: int, gvlVersion: int, policyVersion: int, vendors: array<int, int>, publisherCountryCode: string, requireConsentPurposes?: array<int, int>, atps?: array<int, int>}  $config
     * @param  array<string, array<string, mixed>>  $locales  locale => `$defs/TcfTexts`
     */
    public function __construct(
        public array $config,
        public array $locales,
    ) {}

    /**
     * @return array{vendors: array<int, int>, policyVersion: int, atps: array<int, int>, restrictions: array<int, int>}
     */
    public function scope(): array
    {
        return [
            'vendors' => $this->config['vendors'],
            'policyVersion' => $this->config['policyVersion'],
            'atps' => $this->config['atps'] ?? [],
            'restrictions' => $this->config['requireConsentPurposes'] ?? [],
        ];
    }

    public function hasVendor(?int $vendor): bool
    {
        return $vendor !== null && in_array($vendor, $this->config['vendors'], true);
    }
}
