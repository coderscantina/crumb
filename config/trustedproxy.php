<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Trusted proxies
|--------------------------------------------------------------------------
|
| The load balancers or CDNs in front of the app, as comma-separated
| addresses or CIDRs. Laravel's TrustProxies middleware reads this key, so
| it survives `config:cache`. Behind them the client address comes from
| X-Forwarded-For; consent records store its network and the region lookup
| answers for it (docs/consent-records.md). Hosted crumb names the VPC.
|
*/

return [

    'proxies' => env('TRUSTED_PROXIES'),

];
