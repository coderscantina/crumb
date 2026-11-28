<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The domain whose subdomains share one consent (0021): a domain every one
 * of the project's `domains` is, or is a subdomain of, so the browser
 * accepts the consent cookie on each of them. Check its form with Domain.
 */
final class CookieDomain implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> */
    private array $data = [];

    /**
     * @param  array<string, mixed>  $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $domains = is_array($this->data['domains'] ?? null) ? $this->data['domains'] : [];
        $outside = array_filter($domains, fn (mixed $domain): bool => ! is_string($domain) || ! is_string($value)
            || ($domain !== $value && ! str_ends_with($domain, ".{$value}")));

        if ($outside !== []) {
            $fail('projects.cookieDomain')->translate(['domain' => (string) reset($outside)]);
        }
    }
}
