<?php

declare(strict_types=1);

namespace App\Actions\Scanning;

use App\Enums\FindingType;
use App\Models\Category;
use App\Models\Project;
use App\Models\ScanFinding;
use App\Models\Service;
use Illuminate\Support\Collection;

/**
 * Which of a project's services a finding belongs to, with the runtime's own
 * rules (packages/runtime): a cookie or storage name is exact or a prefix
 * ending in `*`, a host is exact or `*.` and a suffix. A cookie also belongs
 * to a service whose hosts include the cookie's domain.
 *
 * A violation is anything set before consent that is not a necessary
 * service's (scanner protocol, passes).
 */
final readonly class FindingMatcher
{
    /**
     * @param  Collection<int, Service>  $services  with `category` loaded
     */
    public function __construct(private Collection $services) {}

    public static function for(Project $project): self
    {
        return new self(Service::query()->withoutTeamScope()->where('project_id', $project->id)
            ->with(['category' => fn ($query) => $query->withoutTeamScope()])
            ->orderBy('id')
            ->get());
    }

    public function service(ScanFinding $finding): ?Service
    {
        return $this->services->first(fn (Service $service): bool => match ($finding->type) {
            FindingType::Cookie => array_any($service->cookies, fn (array $cookie): bool => self::matches($cookie['name'], $finding->name))
                || ($finding->scope !== null && array_any($service->hosts, fn (string $host): bool => self::matchesHost($host, ltrim($finding->scope, '.')))),
            FindingType::Storage => array_any($service->storage, fn (array $item): bool => $item['type'] === $finding->scope && self::matches($item['key'], $finding->name)),
            FindingType::Request => array_any($service->hosts, fn (string $host): bool => self::matchesHost($host, $finding->name)),
        });
    }

    public function isViolation(ScanFinding $finding, ?Service $service = null): bool
    {
        $service ??= $this->service($finding);

        return $finding->before_consent && $service?->category->key !== Category::NECESSARY;
    }

    /** Exact name, or a prefix ending in `*`. */
    public static function matches(string $pattern, string $name): bool
    {
        return str_ends_with($pattern, '*') ? str_starts_with($name, substr($pattern, 0, -1)) : $name === $pattern;
    }

    /** Exact host, or `*.` and a suffix. */
    public static function matchesHost(string $pattern, string $host): bool
    {
        return str_starts_with($pattern, '*.') ? str_ends_with($host, substr($pattern, 1)) : $host === $pattern;
    }
}
