/**
 * The two pieces of code in deploy/aws/edge.yaml, read straight from the template so there is one copy: the
 * CloudFront Function that turns the viewer's country into x-crumb-region, and the Lambda behind the pointer that
 * puts `self.crumbRegion` in front of the project file. Then the distribution's routing.
 *
 *   bun test deploy/aws
 */
import { expect, test } from 'bun:test'

interface Template {
  Resources: Record<string, { Type: string; Properties: Record<string, unknown> }>
}

const template = Bun.YAML.parse(
  await Bun.file(new URL('../edge.yaml', import.meta.url)).text()
) as Template
const resource = (name: string) => template.Resources[name]?.Properties ?? {}

type Headers = Record<string, { value: string }>
type ViewerRequest = { request: { uri: string; headers: Headers } }

// What the stack sets on the function.
process.env.BUCKET = 'crumb-banners'

const regionHandler = new Function(
  `${resource('RegionFunction').FunctionCode as string}\nreturn handler;`
)() as (event: ViewerRequest) => ViewerRequest['request']

function region(headers: Record<string, string>): string | undefined {
  const event = {
    request: {
      uri: '/crumb/p_abc123def456.js',
      headers: Object.fromEntries(Object.entries(headers).map(([k, v]) => [k, { value: v }])),
    },
  }
  return regionHandler(event).headers['x-crumb-region']?.value
}

interface StoredObject {
  body: string
  ContentType?: string
  CacheControl?: string
}

/** Loads the Lambda's inline source as CommonJS, with a stand-in for @aws-sdk/client-s3. */
function pointerOrigin(objects: Record<string, StoredObject>, failure?: Error) {
  const requested: Array<{ Bucket: string; Key: string }> = []
  class GetObjectCommand {
    constructor(readonly input: { Bucket: string; Key: string }) {}
  }
  class S3Client {
    async send(command: GetObjectCommand) {
      requested.push(command.input)
      if (failure) throw failure
      const object = objects[command.input.Key]
      if (!object)
        throw Object.assign(new Error('The specified key does not exist.'), { name: 'NoSuchKey' })
      return { ...object, Body: { transformToString: async () => object.body } }
    }
  }
  const module = {
    exports: {} as {
      handler?: (
        event: unknown
      ) => Promise<{ statusCode: number; headers: Record<string, string>; body: string }>
    },
  }
  const code = (resource('PointerFunction').Code as { ZipFile: string }).ZipFile
  new Function('module', 'exports', 'require', code)(module, module.exports, (name: string) => {
    if (name !== '@aws-sdk/client-s3') throw new Error(`unexpected require ${name}`)
    return { S3Client, GetObjectCommand }
  })
  const handler = module.exports.handler!
  return {
    requested,
    invoke: (rawPath: string, headers: Record<string, string> = {}) =>
      handler({ rawPath, headers }),
  }
}

const project = {
  body: 'self.crumbConfig={"project":"abc123def456"};\n/*loader*/',
  ContentType: 'text/javascript; charset=utf-8',
  CacheControl: 'public, max-age=300, stale-while-revalidate=86400',
}

test("the region is the viewer's country, or US-<state> in the United States", () => {
  expect(
    region({ 'cloudfront-viewer-country': 'AT', 'cloudfront-viewer-country-region': '9' })
  ).toBe('AT')
  expect(
    region({ 'cloudfront-viewer-country': 'GB', 'cloudfront-viewer-country-region': 'ENG' })
  ).toBe('GB')
  expect(
    region({ 'cloudfront-viewer-country': 'US', 'cloudfront-viewer-country-region': 'CA' })
  ).toBe('US-CA')
  expect(region({ 'cloudfront-viewer-country': 'US' })).toBe('US')
  expect(region({})).toBeUndefined()
})

test('a region the viewer sends, or a malformed country, never reaches the cache key', () => {
  expect(region({ 'x-crumb-region': 'US-CA' })).toBeUndefined()
  expect(region({ 'x-crumb-region': 'US-CA', 'cloudfront-viewer-country': 'DE' })).toBe('DE')
  expect(region({ 'cloudfront-viewer-country': 'A"' })).toBeUndefined()
  expect(
    region({ 'cloudfront-viewer-country': 'US', 'cloudfront-viewer-country-region': 'CA";x' })
  ).toBe('US')
  // US-<state> is two letters, the only shape a consent beacon accepts.
  expect(
    region({ 'cloudfront-viewer-country': 'US', 'cloudfront-viewer-country-region': '123' })
  ).toBe('US')
})

test("the pointer comes back with the region in front and the project file's own headers", async () => {
  const origin = pointerOrigin({ 'crumb/p_abc123def456.js': project })

  const answer = await origin.invoke('/crumb/p_abc123def456.js', { 'x-crumb-region': 'US-CA' })

  expect(origin.requested).toEqual([{ Bucket: 'crumb-banners', Key: 'crumb/p_abc123def456.js' }])
  expect(answer).toEqual({
    statusCode: 200,
    headers: {
      'content-type': 'text/javascript; charset=utf-8',
      'cache-control': 'public, max-age=300, stale-while-revalidate=86400',
    },
    body: `self.crumbRegion="US-CA";${project.body}`,
  })
})

test("the function's output is the Lambda's input: a visitor in Austria gets AT", async () => {
  const origin = pointerOrigin({ 'crumb/p_abc123def456.js': project })
  const viewer = regionHandler({
    request: {
      uri: '/crumb/p_abc123def456.js',
      headers: { 'cloudfront-viewer-country': { value: 'AT' } },
    },
  })
  const forwarded = Object.fromEntries(
    Object.entries(viewer.headers).map(([name, header]) => [name, header.value])
  )

  expect((await origin.invoke('/crumb/p_abc123def456.js', forwarded)).body).toStartWith(
    'self.crumbRegion="AT";self.crumbConfig='
  )
})

test('without a region, or with one that is not a region, the pointer is the project file unchanged', async () => {
  const origin = pointerOrigin({ 'crumb/p_abc123def456.js': project })

  expect((await origin.invoke('/crumb/p_abc123def456.js')).body).toBe(project.body)
  expect(
    (await origin.invoke('/crumb/p_abc123def456.js', { 'x-crumb-region': 'AT";alert(1);//' })).body
  ).toBe(project.body)
  expect(
    (await origin.invoke('/crumb/p_abc123def456.js', { 'x-crumb-region': 'DE-BY' })).body
  ).toBe(project.body)
})

test('only pointers are read; a missing one is a short-lived 404 and other failures surface', async () => {
  const origin = pointerOrigin({
    'crumb/p_abc123def456.js': project,
    'crumb/secret.txt': { body: 'no' },
  })

  for (const path of [
    '/crumb/secret.txt',
    '/p_abc123def456.js',
    '/crumb/p_abc123def456.v3.js',
    '/crumb/l/abc.v1/en.json',
    '/crumb/p_../x.js',
  ]) {
    expect({ path, status: (await origin.invoke(path)).statusCode }).toEqual({ path, status: 404 })
  }
  expect(await origin.invoke('/crumb/p_zzzzzzzzzzzz.js')).toEqual({
    statusCode: 404,
    headers: { 'cache-control': 'public, max-age=60' },
    body: '',
  })
  expect(origin.requested.map((request) => request.Key)).toEqual(['crumb/p_zzzzzzzzzzzz.js'])
  await expect(
    pointerOrigin({}, Object.assign(new Error('denied'), { name: 'AccessDenied' })).invoke(
      '/crumb/p_abc123def456.js'
    )
  ).rejects.toThrow('denied')
})

const patterns = ['crumb/p_*.v*.js', 'crumb/p_*.js', 'crumb/l/*', 'crumb/*']

test('the distribution sends banner files to the bucket and the pointer, and the rest to the app uncached', () => {
  const config = resource('Distribution').DistributionConfig as {
    DefaultCacheBehavior: {
      TargetOriginId: string
      CachePolicyId: string
      OriginRequestPolicyId: string
    }
    CacheBehaviors: Array<{
      PathPattern: string
      TargetOriginId: string
      ResponseHeadersPolicyId?: string
      FunctionAssociations?: unknown[]
    }>
  }
  const behaviors = config.CacheBehaviors.map(
    ({ PathPattern, TargetOriginId, ResponseHeadersPolicyId, FunctionAssociations }) => ({
      PathPattern,
      TargetOriginId,
      // Bun's YAML parser drops the !Ref tag and keeps the logical id.
      cors: ResponseHeadersPolicyId === 'LocaleCorsPolicy',
      regionFunction: (FunctionAssociations ?? []).length === 1,
    })
  )

  expect(behaviors).toEqual([
    { PathPattern: patterns[0], TargetOriginId: 'bucket', cors: false, regionFunction: false },
    { PathPattern: patterns[1], TargetOriginId: 'pointer', cors: false, regionFunction: true },
    { PathPattern: patterns[2], TargetOriginId: 'bucket', cors: true, regionFunction: false },
    { PathPattern: patterns[3], TargetOriginId: 'bucket', cors: false, regionFunction: false },
  ])
  // Managed-CachingDisabled and Managed-AllViewer: every header (Host too), cookie and query string.
  expect(config.DefaultCacheBehavior).toMatchObject({
    TargetOriginId: 'app',
    CachePolicyId: '4135ea2d-6df8-44a3-9df3-4b5a84be39ad',
    OriginRequestPolicyId: '216adef6-5c7f-47e4-b989-5492eafa07d3',
  })
  const pointerKey = (
    resource('PointerCachePolicy').CachePolicyConfig as {
      ParametersInCacheKeyAndForwardedToOrigin: { HeadersConfig: { Headers: string[] } }
    }
  ).ParametersInCacheKeyAndForwardedToOrigin.HeadersConfig.Headers
  expect(pointerKey).toEqual(['x-crumb-region'])
  // CloudFront answers a CORS request only when every request header is allowed; browsers add their own.
  expect(resource('LocaleCorsPolicy').ResponseHeadersPolicyConfig).toMatchObject({
    CorsConfig: {
      AccessControlAllowOrigins: { Items: ['*'] },
      AccessControlAllowHeaders: { Items: ['*'] },
      AccessControlAllowCredentials: false,
    },
  })
  expect(resource('BannerBucket').PublicAccessBlockConfiguration).toEqual({
    BlockPublicAcls: true,
    BlockPublicPolicy: true,
    IgnorePublicAcls: true,
    RestrictPublicBuckets: true,
  })
})

test('CloudFront path patterns match the URLs a publish writes, and only those', () => {
  // CloudFront patterns: * is any run of characters, matched against the path without its leading slash.
  const matches = (pattern: string, path: string) =>
    new RegExp(`^${pattern.replace(/[.]/g, '\\.').replace(/\*/g, '.*')}$`).test(path)
  const route = (path: string) => patterns.find((pattern) => matches(pattern, path)) ?? 'app'

  expect(route('crumb/p_abc123def456.v12.js')).toBe('crumb/p_*.v*.js')
  expect(route('crumb/p_vvvvvvvvvvvv.js')).toBe('crumb/p_*.js')
  expect(route('crumb/p_abc123def456.js')).toBe('crumb/p_*.js')
  expect(route('crumb/l/abc123def456.v12/de.json')).toBe('crumb/l/*')
  expect(route('crumb/crumb-ui.0123456789.js')).toBe('crumb/*')
  expect(route('crumb/crumb-tcf.0123456789.js')).toBe('crumb/*')
  expect(route('api/consent')).toBe('app')
  expect(route('projects/1')).toBe('app')
})
