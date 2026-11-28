<?php

declare(strict_types=1);

namespace Tests\Feature\Consent;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Behind a load balancer or CDN the visitor's address must come from
 * X-Forwarded-For, or every consent record holds the proxy's network. The
 * proxies are read from config, so they still apply once production has run
 * `config:cache` and the environment no longer carries TRUSTED_PROXIES.
 */
#[CoversClass(TrustProxies::class)]
final class TrustedProxiesTest extends TestCase
{
    private const string CLIENT_IP = <<<'PHP'
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\Contracts\Http\Kernel::class)->bootstrap();
        $request = Illuminate\Http\Request::create('/', 'GET', server: ['REMOTE_ADDR' => '10.0.3.7', 'HTTP_X_FORWARDED_FOR' => '198.51.100.23, 203.0.113.9']);
        $response = $app->make(Illuminate\Http\Middleware\TrustProxies::class)->handle($request, fn ($r) => new Illuminate\Http\Response($r->ip()));
        echo json_encode(['cached' => $app->configurationIsCached(), 'ip' => $response->getContent()]);
        PHP;

    #[Test]
    public function a_cached_config_still_trusts_the_proxies_named_when_it_was_cached(): void
    {
        $cache = storage_path('framework/testing/trusted-proxies-config.php');
        File::ensureDirectoryExists(dirname($cache));

        try {
            Process::path(base_path())
                ->env(['APP_CONFIG_CACHE' => $cache, 'TRUSTED_PROXIES' => '10.0.0.0/16'])
                ->run(['php', 'artisan', 'config:cache'])
                ->throw();

            // The variable is gone, as it is for a web server that only ever
            // read it from .env before config:cache.
            $result = Process::path(base_path())
                ->env(['APP_CONFIG_CACHE' => $cache, 'TRUSTED_PROXIES' => false])
                ->run(['php', '-r', self::CLIENT_IP])
                ->throw();
        } finally {
            File::delete($cache);
        }

        // The load balancer at 10.0.3.7 is trusted; the rightmost untrusted
        // hop is the visitor, and a forged entry left of it is ignored.
        $this->assertSame(['cached' => true, 'ip' => '203.0.113.9'], json_decode($result->output(), true));
    }

    #[Test]
    public function without_trusted_proxies_the_forwarded_header_is_ignored(): void
    {
        config(['trustedproxy.proxies' => null]);

        $request = $this->app['request']->create('/', 'GET', server: ['REMOTE_ADDR' => '10.0.3.7', 'HTTP_X_FORWARDED_FOR' => '203.0.113.9']);
        $ip = (new TrustProxies)->handle($request, fn ($r) => response($r->ip()))->getContent();

        $this->assertSame('10.0.3.7', $ip);
    }
}
