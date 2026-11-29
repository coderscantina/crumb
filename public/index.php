<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// A fresh upload of the shared-host zip has no .env yet: the web installer
// answers until it has written one (installer/index.php, decision 0014).
if (! is_file(__DIR__.'/../.env') && is_file(__DIR__.'/../installer/index.php')) {
    require __DIR__.'/../installer/index.php';
}

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
