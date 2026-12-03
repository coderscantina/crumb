<?php

declare(strict_types=1);

namespace Tests\Feature\Publishing;

use App\Actions\Publishing\WritePublication;
use App\Enums\ClientRights;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\RequestInterface;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

/**
 * A publish through the real S3 driver and AWS SDK on the `crumb-s3` disk.
 * The SDK's HTTP handler is a small in-process S3 (no Docker, no network):
 * it keeps what is PUT and answers HEAD and GET, so the test sees the exact
 * requests S3 would get, headers included.
 */
#[CoversClass(WritePublication::class)]
final class S3PublishTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;

    /** @var array<string, array{body: string, headers: array<string, string>}> */
    private array $objects = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakePublishing();
        config([
            'crumb.publish.disk' => 'crumb-s3',
            'filesystems.disks.crumb-s3.bucket' => 'crumb-banners',
            'filesystems.disks.crumb-s3.root' => 'crumb',
            'filesystems.disks.crumb-s3.endpoint' => 'https://s3.test',
            'filesystems.disks.crumb-s3.use_path_style_endpoint' => true,
            'filesystems.disks.crumb-s3.key' => 'test',
            'filesystems.disks.crumb-s3.secret' => 'test',
            'filesystems.disks.crumb-s3.http_handler' => $this->s3(...),
        ]);
        Storage::forgetDisk('crumb-s3');
        $this->createAndActAs(role: 'admin');
    }

    #[Test]
    public function every_file_reaches_the_bucket_with_its_content_type_and_cache_control_and_no_public_acl(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);

        $this->mutate('projects.publish', ['id' => $project->id])->assertOk()->assertJsonPath('result.configVersion', 1);

        $key = $project->key;
        $immutable = 'public, max-age=31536000, immutable';
        $javascript = 'text/javascript; charset=utf-8';
        $json = 'application/json; charset=utf-8';
        $expected = [
            'crumb/crumb-button.0123456789.js' => [$javascript, $immutable],
            'crumb/crumb-cookies.0123456789.js' => [$javascript, $immutable],
            'crumb/crumb-ui.0123456789.js' => [$javascript, $immutable],
            "crumb/l/{$key}.v1/de.json" => [$json, $immutable],
            "crumb/l/{$key}.v1/en.json" => [$json, $immutable],
            "crumb/p_{$key}.js" => [$javascript, 'public, max-age=300, stale-while-revalidate=86400'],
            "crumb/p_{$key}.v1.js" => [$javascript, $immutable],
        ];

        $written = array_map(fn (array $object): array => [$object['headers']['content-type'], $object['headers']['cache-control']], $this->objects);
        ksort($written);
        $this->assertSame($expected, $written);

        foreach ($this->objects as $path => $object) {
            $this->assertSame('private', $object['headers']['x-amz-acl'], $path);
        }
        $this->assertSame($this->objects["crumb/p_{$key}.v1.js"]['body'], Storage::disk('crumb-s3')->get("p_{$key}.js"));
    }

    #[Test]
    public function a_republish_skips_the_ui_chunk_already_in_the_bucket_and_moves_the_pointer(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $this->mutate('projects.publish', ['id' => $project->id])->assertOk();
        $this->objects['crumb/crumb-ui.0123456789.js']['body'] = 'kept';

        $this->mutate('projects.publish', ['id' => $project->id])->assertOk()->assertJsonPath('result.configVersion', 2);

        $this->assertSame('kept', $this->objects['crumb/crumb-ui.0123456789.js']['body']);
        $this->assertSame($this->objects["crumb/p_{$project->key}.v2.js"]['body'], $this->objects["crumb/p_{$project->key}.js"]['body']);
    }

    /**
     * The bucket, for path-style requests to https://s3.test/crumb-banners/<key>.
     *
     * @param  array<string, mixed>  $options
     */
    private function s3(RequestInterface $request, array $options): PromiseInterface
    {
        $path = rawurldecode(substr($request->getUri()->getPath(), strlen('/crumb-banners/')));
        $object = $this->objects[$path] ?? null;

        // exists() also asks whether the path is a directory; nothing here is.
        if ($path === '' && str_contains($request->getUri()->getQuery(), 'list-type=2')) {
            return Create::promiseFor(new Response(200, ['Content-Type' => 'application/xml'], '<ListBucketResult><KeyCount>0</KeyCount></ListBucketResult>'));
        }

        $response = match ($request->getMethod()) {
            'PUT' => $this->store($path, $request),
            'HEAD' => $object === null ? new Response(404) : new Response(200, ['Content-Length' => (string) strlen($object['body'])]),
            'GET' => $object === null
                ? new Response(404, ['Content-Type' => 'application/xml'], '<Error><Code>NoSuchKey</Code></Error>')
                : new Response(200, ['Content-Type' => $object['headers']['content-type']], $object['body']),
            default => new Response(405),
        };

        // The SDK expects a failed request as a rejection carrying the
        // response, the way its own Guzzle handler reports one.
        return $response->getStatusCode() < 400
            ? Create::promiseFor($response)
            : Create::rejectionFor(['exception' => new RequestException('S3 answered '.$response->getStatusCode(), $request, $response), 'response' => $response, 'connection_error' => false]);
    }

    private function store(string $path, RequestInterface $request): Response
    {
        $headers = [];
        foreach (['content-type', 'cache-control', 'x-amz-acl'] as $name) {
            $headers[$name] = $request->getHeaderLine($name);
        }
        $this->objects[$path] = ['body' => (string) $request->getBody(), 'headers' => $headers];

        return new Response(200, ['ETag' => '"'.md5($this->objects[$path]['body']).'"']);
    }
}
