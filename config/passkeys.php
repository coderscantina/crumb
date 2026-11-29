<?php

declare(strict_types=1);

/*
 * Passkeys (laravel/passkeys). Only its actions are used; crumb's own routes
 * in routes/auth.php run the ceremonies, so the package's route, guard and
 * middleware settings do not apply.
 */
return [

    // Passkeys are bound to this host. Changing APP_URL's host orphans every
    // passkey registered before.
    'relying_party_id' => parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST),

    'allowed_origins' => [env('APP_URL', 'http://localhost')],

    // Five minutes, in milliseconds: the browser's prompt and how long a
    // challenge stays valid in the session. The sign-in page keeps a
    // conditional request open while the person types, so one minute is
    // too short.
    'timeout' => 300_000,

];
