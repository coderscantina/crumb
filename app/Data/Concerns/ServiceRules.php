<?php

declare(strict_types=1);

namespace App\Data\Concerns;

/**
 * The field rules of a service, as `$defs/Service` and `$defs/ServiceText`
 * constrain them, shared by create and update.
 */
trait ServiceRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:128'],
            'vendor' => ['required', 'string', 'max:128'],
            'description' => ['required', 'string', 'max:2000'],
            'privacyPolicyUrl' => ['required', 'string', 'max:2048', 'url:http,https'],
            'hosts' => ['present', 'array', 'max:50'],
            'hosts.*' => ['string', 'distinct', 'max:253', 'regex:/^(\*\.)?[a-z0-9.-]+$/'],
            'cookies' => ['present', 'array', 'max:100'],
            'cookies.*.name' => ['required', 'string', 'max:128', 'regex:/^[^\s;=,*]+\*?$/'],
            'cookies.*.retentionDays' => ['nullable', 'integer', 'min:0', 'max:36500'],
            'storage' => ['present', 'array', 'max:100'],
            'storage.*.type' => ['required', 'in:local,session'],
            'storage.*.key' => ['required', 'string', 'min:1', 'max:128'],
            'consentMode' => ['present', 'array'],
            'consentMode.*' => ['string', 'distinct', 'in:ad_storage,ad_user_data,ad_personalization,analytics_storage,functionality_storage,personalization_storage,security_storage'],
        ];
    }
}
