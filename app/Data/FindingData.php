<?php

declare(strict_types=1);

namespace App\Data;

use App\Actions\Scanning\FindingMatcher;
use App\Enums\FindingType;
use App\Enums\MatchSource;
use App\Models\Scan;
use App\Models\ScanFinding;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One thing a scan found, matched against the project's services as they
 * are now. `source` says where `category`, `vendor` and `description` came
 * from: the matching service, the Open Cookie Database or an AI suggestion,
 * which nobody has confirmed. `serviceCatalogKey` is the matching service's
 * catalogue entry, if it came from one. `violation` is set before consent and not a
 * necessary service's.
 */
#[TypeScript]
final class FindingData extends Data
{
    /**
     * @param  array<int, string>  $pages
     * @param  array<int, string>  $initiators
     */
    public function __construct(
        public string $id,
        public FindingType $type,
        public string $name,
        public ?string $scope,
        public bool $beforeConsent,
        public bool $afterConsent,
        public bool $violation,
        public array $pages,
        public ?int $lifetime,
        public ?bool $httpOnly,
        public ?bool $secure,
        public ?string $sameSite,
        public array $initiators,
        public ?MatchSource $source,
        public ?string $serviceKey,
        public ?string $serviceCatalogKey,
        public ?string $serviceName,
        public ?string $category,
        public ?string $vendor,
        public ?string $description,
        public ?string $privacyPolicyUrl,
    ) {}

    /**
     * Every finding of a scan: violations first, then what no service
     * covers, then the rest; cookies, storage, hosts; by name.
     *
     * @return array<int, self>
     */
    public static function ofScan(Scan $scan, FindingMatcher $matcher): array
    {
        $order = [FindingType::Cookie->value => 0, FindingType::Storage->value => 1, FindingType::Request->value => 2];

        return $scan->findings
            ->map(fn (ScanFinding $finding): self => self::fromModel($finding, $matcher))
            ->sortBy([
                fn (self $a, self $b): int => $b->violation <=> $a->violation,
                fn (self $a, self $b): int => ($a->serviceKey !== null) <=> ($b->serviceKey !== null),
                fn (self $a, self $b): int => $order[$a->type->value] <=> $order[$b->type->value],
                fn (self $a, self $b): int => strcmp($a->name, $b->name),
            ])
            ->values()
            ->all();
    }

    public static function fromModel(ScanFinding $finding, FindingMatcher $matcher): self
    {
        $service = $matcher->service($finding);
        [$source, $about] = match (true) {
            $service !== null => [MatchSource::Service, [
                'category' => $service->category->key,
                'vendor' => $service->vendor,
                'description' => $service->description,
                'privacyPolicyUrl' => $service->privacy_policy_url,
            ]],
            $finding->ocd !== null => [MatchSource::Ocd, $finding->ocd],
            $finding->ai !== null => [MatchSource::Ai, $finding->ai],
            default => [null, []],
        };

        return new self(
            id: $finding->id,
            type: $finding->type,
            name: $finding->name,
            scope: $finding->scope,
            beforeConsent: $finding->before_consent,
            afterConsent: $finding->after_consent,
            violation: $matcher->isViolation($finding, $service),
            pages: $finding->pages,
            lifetime: $finding->details['lifetime'] ?? null,
            httpOnly: $finding->details['httpOnly'] ?? null,
            secure: $finding->details['secure'] ?? null,
            sameSite: $finding->details['sameSite'] ?? null,
            initiators: $finding->details['initiators'] ?? [],
            source: $source,
            serviceKey: $service?->key,
            serviceCatalogKey: $service?->catalog_key,
            serviceName: $service?->name,
            category: $about['category'] ?? null,
            vendor: ($about['vendor'] ?? '') ?: null,
            description: ($about['description'] ?? '') ?: null,
            privacyPolicyUrl: ($about['privacyPolicyUrl'] ?? '') ?: null,
        );
    }
}
