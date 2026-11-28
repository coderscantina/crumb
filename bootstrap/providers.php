<?php

declare(strict_types=1);

use App\Providers\AiServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\Providers\NotificationServiceProvider;
use App\Providers\TypeScriptTransformerServiceProvider;
use Spatie\LaravelTypeScriptTransformer\TypeScriptTransformerApplicationServiceProvider;

return [
    AppServiceProvider::class,
    AiServiceProvider::class,
    NotificationServiceProvider::class,
    HorizonServiceProvider::class,
    // A dev dependency for `types:generate`: a `composer install --no-dev`
    // install, such as the shared-host zip, has no transformer to configure.
    ...(class_exists(TypeScriptTransformerApplicationServiceProvider::class) ? [TypeScriptTransformerServiceProvider::class] : []),
];
