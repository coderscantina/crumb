<?php

declare(strict_types=1);

use Crumb\Installer\Installer;

/*
 * The web installer of the shared-host zip (decision 0014,
 * docs/install-shared-host.md). public/index.php hands a request here while
 * the app folder has no .env; this file returns to it, and so to Laravel,
 * when the app is configured some other way, and otherwise answers the
 * request itself and exits.
 *
 * It runs before Composer's autoloader on purpose: the autoloader stops on a
 * PHP older than 8.5 with a bare 500, and telling the person which version
 * to pick is the installer's first job. This file therefore parses on any
 * PHP 7 and Installer.php on PHP 8.1.
 */

$crumbBase = dirname(__DIR__);
$crumbEnv = getenv('APP_ENV');

// Configured without a .env: the real environment carries the key (the
// Docker image, the e2e scripts), APP_ENV names an env file of its own
// (bin/smoke-shared-host), or the config is cached.
if (getenv('APP_KEY') || ! empty($_SERVER['APP_KEY']) || ! empty($_ENV['APP_KEY'])
    || is_file($crumbBase.'/bootstrap/cache/config.php')
    || (is_string($crumbEnv) && preg_match('/^[A-Za-z0-9_-]+$/', $crumbEnv) === 1 && is_file($crumbBase.'/.env.'.$crumbEnv))) {
    return;
}

if (version_compare(PHP_VERSION, '8.1.0', '<')) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'crumb needs PHP 8.5. This host runs PHP '.PHP_VERSION.'. Pick PHP 8.5 for this domain in the hosting panel, then reload this page.';
    exit;
}

require __DIR__.'/Installer.php';

(new Installer($crumbBase))->handle();

exit;
