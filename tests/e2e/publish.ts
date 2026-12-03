/**
 * End to end: a project made and published in the admin works on a fixture site.
 *
 *   bun run build && bun tests/e2e/publish.ts [--screenshots]
 *
 * Boots the app in shared-host mode on SQLite with the dev seed, drives the
 * admin in Chromium (a project for the seeded "Demo client", which approves
 * before publish, with GA4 and the Meta pixel from the catalogue), and lets
 * the client approve. A small server then plays the static host: the
 * published directory on crumb.localhost with the headers of
 * public/crumb/.htaccess, and the fixture shop and its fake vendors
 * (packages/fixtures). The shop must block both tags until Accept all, a
 * text-only publish must keep the visitor's choice, and adding a service must
 * ask again. Every published config and locale file is validated against
 * docs/contracts/schema.v1.json. With --screenshots, the admin pages are shot
 * at 360, 768 and 1280 px in light and dark into evidence/m04/.
 */
import { type ChildProcess, spawn } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { mkdir, mkdtemp, readdir, rm } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join, normalize } from 'node:path'

import { type Browser, type BrowserContext, chromium, type Page } from 'playwright'

import { paths } from '../../packages/fixtures/src/paths.ts'
import { schemaErrors } from '../../packages/fixtures/src/schema.ts'

const root = new URL('../../', import.meta.url).pathname
const shots = process.argv.includes('--screenshots')
const APP_PORT = 8791
const SITE_PORT = 8792
const app = `http://127.0.0.1:${APP_PORT}`
const crumbHost = `http://crumb.localhost:${SITE_PORT}`
const shop = `http://shop.localhost:${SITE_PORT}/`

const work = await mkdtemp(join(tmpdir(), 'crumb-e2e-'))
const publishRoot = join(work, 'published')
await mkdir(publishRoot)

const env = {
  ...process.env,
  APP_ENV: 'local',
  APP_DEBUG: 'true',
  APP_KEY: `base64:${randomBytes(32).toString('base64')}`,
  APP_URL: app,
  CRUMB_MODE: 'shared',
  DB_CONNECTION: 'sqlite',
  DB_DATABASE: join(work, 'db.sqlite'),
  MAIL_MAILER: 'array',
  CRUMB_PUBLISH_ROOT: publishRoot,
  CRUMB_PUBLISH_URL: crumbHost,
  CRUMB_CONSENT_ENDPOINT: `${crumbHost}/api/consent`,
  // One worker: SQLite without a busy timeout fails a write that meets
  // another, which a shared host on MySQL never sees.
  PHP_CLI_SERVER_WORKERS: '1',
}

const problems: string[] = []
const check = (ok: boolean, what: string) => {
  console.log(`${ok ? '✓' : '✗'} ${what}`)
  if (!ok) problems.push(what)
}

await Bun.write(env.DB_DATABASE, '')
await run(['php', 'artisan', 'migrate:fresh', '--seed', '--force'])
// PHP's built-in server, as bin/smoke-shared-host runs it. Its own process
// group, so stopping it also stops the workers it forks.
const server = spawn(
  'php',
  [
    '-S',
    `127.0.0.1:${APP_PORT}`,
    '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
  ],
  {
    cwd: join(root, 'public'),
    env,
    stdio: 'ignore',
    detached: true,
  }
)
const beacons: unknown[] = []
const site = serveSite()
let browser: Browser | undefined

try {
  await waitFor(`${app}/up`)
  browser = await chromium.launch()

  const agency = await signedIn(browser, 'owner')
  const client = await signedIn(browser, 'client')
  const admin = await agency.newPage()

  // Work item 1 and 2: a project for the client, services from the catalogue.
  await admin.goto(`${app}/projects`)
  await admin.getByRole('button', { name: 'New project' }).click()
  const create = admin.getByRole('dialog')
  await create.getByLabel('Name').fill('Fixture shop')
  await create.getByLabel('Domains').fill('shop.localhost')
  await create.getByRole('button', { name: 'New project' }).click()
  await admin.waitForURL(/\/projects\/[0-9a-z]{26}/i)
  const projectUrl = admin.url().split('?')[0] ?? ''
  const key =
    (await admin.locator('pre code').first().textContent())?.match(/p_([a-z0-9]+)\.js/)?.[1] ?? ''
  check(/^[a-z0-9]{12}$/.test(key), `the project has a public key (${key})`)

  await addFromCatalogue(admin, projectUrl, 'Google Analytics 4', 'ga4', 'tags.localhost')
  await addFromCatalogue(admin, projectUrl, 'Meta Pixel', 'meta-pixel', 'pixel.localhost')

  await admin.goto(`${projectUrl}/settings`)
  await admin.getByLabel('Privacy policy').fill(`${crumbHost}/privacy`)
  await admin.getByRole('button', { name: 'Save', exact: true }).click()
  await admin.getByText('Settings saved').waitFor()

  // Work item 6 with approval: the agency asks, the client's person approves.
  await publishWithApproval(admin, client, projectUrl, 1)
  await validatePublished(key)

  // Acceptance 1: the published project blocks and unblocks on the fixture shop.
  const visitor = await browser.newContext()
  // Routing turns the HTTP cache off: a reload must load the new pointer, not
  // the copy a real browser keeps for its five minutes.
  await visitor.route('**/*', (route) => route.continue())
  const page = await visitor.newPage()
  const vendorRequests: string[] = []
  page.on('request', (request) => {
    const host = new URL(request.url()).hostname
    if (host === 'tags.localhost' || host === 'pixel.localhost') vendorRequests.push(host)
  })
  await page.goto(shop)
  await banner(page).waitFor()
  await page.waitForTimeout(1200)
  const before = (await visitor.cookies()).map((cookie) => cookie.name)
  check(
    !before.includes('_ga') && !before.includes('_fbp') && vendorRequests.length === 0,
    'before a choice neither GA4 nor the late-injected pixel loads or sets a cookie'
  )
  await banner(page).getByRole('button', { name: 'Accept all' }).click()
  await page.waitForTimeout(1200)
  const after = (await visitor.cookies()).map((cookie) => cookie.name)
  check(
    after.includes('_ga') && after.includes('_fbp'),
    'after Accept all GA4 and the pixel run and set _ga and _fbp'
  )
  const beacon = beacons.at(-1) as { project?: string; version?: number } | undefined
  check(
    beacon?.project === key && beacon.version === 1 && schemaErrors('Beacon', beacon).length === 0,
    'the beacon names the project and version 1 and is a valid Beacon'
  )

  // Acceptance 2: a text-only change keeps the choice, a new service asks again.
  await admin.goto(`${projectUrl}/texts`)
  await admin.getByRole('tab', { name: 'English' }).click()
  await admin.getByLabel('Title').fill('Cookies, briefly')
  await admin.getByRole('button', { name: 'Save texts' }).click()
  await admin.getByText('Texts saved').waitFor()
  await publishWithApproval(admin, client, projectUrl, 2)
  const v2 = await pointerConfig()
  check(
    v2.version === 2 && v2.scopeVersion === 1,
    `a text-only publish is version 2 with scope version 1 (got ${v2.version}/${v2.scopeVersion})`
  )
  await page.reload()
  await page.waitForTimeout(1200)
  check(
    (await banner(page).count()) === 0,
    'after the text-only publish the visitor is not asked again'
  )

  await addFromCatalogue(admin, projectUrl, 'YouTube', 'youtube', 'video.localhost')
  await publishWithApproval(admin, client, projectUrl, 3)
  const v3 = await pointerConfig()
  check(
    v3.version === 3 && v3.scopeVersion === 2,
    `adding a service publishes version 3 with scope version 2 (got ${v3.version}/${v3.scopeVersion})`
  )
  await page.reload()
  await banner(page)
    .waitFor({ timeout: 5000 })
    .catch(() => null)
  check((await banner(page).count()) > 0, 'after adding a service the visitor is asked again')
  check(
    (await banner(page).textContent())?.includes('Cookies, briefly') === true,
    'the banner shows the overridden English title'
  )
  await validatePublished(key)

  if (shots) await screenshots(browser, projectUrl)
} finally {
  await browser?.close()
  site.stop(true)
  if (server.pid) process.kill(-server.pid)
  await rm(work, { recursive: true, force: true })
}

console.log(
  problems.length
    ? `\n✗ ${problems.length} problem(s)`
    : '\n✓ published project works on the fixture shop'
)
process.exit(problems.length ? 1 : 0)

async function addFromCatalogue(
  page: Page,
  projectUrl: string,
  name: string,
  key: string,
  host: string
): Promise<void> {
  await page.goto(`${projectUrl}/services`)
  await page.getByRole('button', { name: 'Add service' }).first().click()
  const dialog = page.getByRole('dialog')
  // Picked from the catalogue, then its details changed: the fixture site marks its tags with its own key.
  await dialog.getByRole('combobox', { name: /Search by name/ }).fill(name)
  await dialog.getByRole('option', { name: new RegExp(`^${name}(?! \\()`) }).click()
  await dialog.getByRole('button', { name: 'Change details' }).click()
  await dialog.getByLabel('Key').fill(key)
  // The fake vendors live on *.localhost hosts instead of the real ones.
  await dialog.getByLabel('Hosts').fill(host)
  await dialog.getByRole('button', { name: 'Add service' }).click()
  await dialog.waitFor({ state: 'detached' })
  await page.locator(`[data-service="${key}"]`).waitFor()
}

async function publishWithApproval(
  agency: Page,
  client: BrowserContext,
  projectUrl: string,
  version: number
): Promise<void> {
  await agency.goto(projectUrl)
  await agency.getByRole('button', { name: 'Review and publish' }).click()
  await agency
    .getByRole('dialog')
    .getByRole('button', { name: 'Ask the client to approve' })
    .click()
  await agency
    .locator('[data-publish-result]')
    .getByText('It goes live once one of their people approves it')
    .waitFor()

  const page = await client.newPage()
  if (version === 1) {
    // The client's people are asked in their inbox, which leads to the review.
    await drainQueue()
    await page.goto(`${app}/notifications`)
    await page.getByText('Approve version 1 of Fixture shop').click()
    await page.waitForURL(projectUrl)
    check(true, "the client's person is asked in their inbox and led to the review")
  } else {
    await page.goto(projectUrl)
  }
  await page.getByRole('button', { name: 'Approve and publish' }).click()
  // The approval headline names the version too: wait for the request to be gone.
  await page
    .locator('[data-publish-state]:not([data-publish-state="pending"])')
    .getByText(`Version ${version}`)
    .waitFor()
  await page.close()

  if (version === 1) {
    await drainQueue()
    await agency.goto(`${app}/notifications`)
    await agency.getByText('Version 1 of Fixture shop is live').waitFor()
    check(true, 'the person who asked hears that the client approved')
  }
}

/** What `schedule:run` does every minute on a shared host: deliver what is queued. */
async function drainQueue(): Promise<void> {
  await run(['php', 'artisan', 'queue:work', '--queue=reactive,default', '--stop-when-empty'])
}

async function pointerConfig(): Promise<{ version: number; scopeVersion: number }> {
  const files = await readdir(publishRoot)
  const pointer = files.find((file) => /^p_[a-z0-9]+\.js$/.test(file)) ?? ''
  return JSON.parse(configIn(await Bun.file(join(publishRoot, pointer)).text()))
}

async function validatePublished(key: string): Promise<void> {
  const files = (await readdir(publishRoot, { recursive: true })).map(String)
  let configs = 0
  let locales = 0
  for (const file of files) {
    const path = join(publishRoot, file)
    if (/^p_[a-z0-9]+(\.v\d+)?\.js$/.test(file)) {
      const errors = schemaErrors('Config', JSON.parse(configIn(await Bun.file(path).text())))
      if (errors.length) problems.push(`${file}: ${errors.join('; ')}`)
      configs++
    } else if (file.endsWith('.json')) {
      const errors = schemaErrors('LocaleFile', await Bun.file(path).json())
      if (errors.length) problems.push(`${file}: ${errors.join('; ')}`)
      locales++
    }
  }
  check(
    files.some((file) => /^crumb-ui\.[0-9a-f]+\.js$/.test(file)),
    "the runtime's UI chunk is published beside the project files"
  )
  check(
    configs > 0 && locales > 0 && files.includes(`p_${key}.js`),
    `${configs} published configs and ${locales} locale files validate against the schema`
  )
}

function configIn(source: string): string {
  return source.slice('self.crumbConfig='.length, source.indexOf(';\n'))
}

function banner(page: Page) {
  return page.locator('[data-crumb-banner] .layer').first()
}

async function signedIn(
  browser: Browser,
  role: string,
  colorScheme: 'light' | 'dark' = 'light',
  width = 1280
): Promise<BrowserContext> {
  const context = await browser.newContext({
    colorScheme,
    viewport: { width, height: 1100 },
    locale: 'en-GB',
  })
  const page = await context.newPage()
  await page.goto(`${app}/dev/login/${role}`)
  await page.waitForURL(`${app}/`)
  await page.close()
  return context
}

async function screenshots(browser: Browser, projectUrl: string): Promise<void> {
  const out = join(root, 'evidence/m04')
  await mkdir(out, { recursive: true })
  const pages: [string, string, string][] = [
    ['owner', 'projects', `${app}/projects`],
    ['owner', 'project-overview', projectUrl],
    ['owner', 'project-services', `${projectUrl}/services`],
    ['owner', 'project-texts', `${projectUrl}/texts`],
    ['owner', 'project-theme', `${projectUrl}/theme`],
    ['owner', 'project-policy', `${projectUrl}/policy`],
    ['owner', 'clients', `${app}/clients`],
    ['client', 'client-project', projectUrl],
  ]
  for (const scheme of ['light', 'dark'] as const) {
    for (const width of [360, 768, 1280]) {
      for (const role of ['owner', 'client']) {
        const context = await signedIn(browser, role, scheme, width)
        const page = await context.newPage()
        for (const [who, name, url] of pages) {
          if (who !== role) continue
          await page.goto(url)
          await page.waitForLoadState('networkidle')
          // The banner preview fades in; let it settle.
          await page.waitForTimeout(name === 'project-theme' ? 1500 : 400)
          await page.screenshot({
            path: join(out, `${name}-${width}-${scheme}.png`),
            fullPage: true,
          })
        }
        await context.close()
      }
    }
  }
  console.log(`✓ screenshots in ${out}`)
}

function serveSite() {
  const types: Record<string, string> = {
    js: 'text/javascript; charset=utf-8',
    json: 'application/json; charset=utf-8',
    html: 'text/html; charset=utf-8',
  }
  const withPorts = (body: string) =>
    body.replace(/(\/\/[a-z0-9-]+\.localhost)\//g, `$1:${SITE_PORT}/`)

  return Bun.serve({
    hostname: '127.0.0.1',
    port: SITE_PORT,
    async fetch(request) {
      const url = new URL(request.url)
      if (url.hostname === 'crumb.localhost') {
        if (request.method === 'POST' && url.pathname === '/api/consent') {
          beacons.push(JSON.parse(await request.text()))
          return new Response(null, {
            status: 204,
            headers: { 'access-control-allow-origin': '*' },
          })
        }
        // The headers public/crumb/.htaccess sets on a shared host.
        const file = Bun.file(join(publishRoot, normalize(url.pathname).replace(/^\/+/, '')))
        if (!(await file.exists())) return new Response('not found', { status: 404 })
        const name = url.pathname.split('/').pop() ?? ''
        const headers = new Headers({
          'content-type': types[name.split('.').pop() ?? ''] ?? 'application/octet-stream',
        })
        headers.set(
          'cache-control',
          /^p_[a-z0-9]+\.js$/.test(name)
            ? 'public, max-age=300, stale-while-revalidate=86400'
            : 'public, max-age=31536000, immutable'
        )
        if (name.endsWith('.json')) headers.set('access-control-allow-origin', '*')
        return new Response(file, { headers })
      }

      const site =
        url.hostname === 'shop.localhost'
          ? join(paths.fixtures, 'sites/shop')
          : join(paths.fixtures, 'vendors', url.hostname)
      const relative = normalize(url.pathname).replace(/^\/+/, '')
      for (const candidate of [relative, `${relative}.html`, join(relative, 'index.html')]) {
        const file = Bun.file(join(site, candidate))
        if (!candidate.includes('_headers') && (await file.exists()) && file.size > 0) {
          const extra: Record<string, string> = await Bun.file(join(site, '_headers.json'))
            .json()
            .then((all) => all[url.pathname] ?? {})
            .catch(() => ({}))
          const key =
            (await readdir(publishRoot)).find((f) => /^p_[a-z0-9]+\.js$/.test(f))?.slice(2, -3) ??
            'none'
          const body = withPorts((await file.text()).replaceAll('{{project}}', key))
          return new Response(body, { headers: { 'content-type': file.type, ...extra } })
        }
      }
      return new Response('not found', { status: 404 })
    },
  })
}

async function run(command: string[]): Promise<void> {
  const child: ChildProcess = spawn(command[0] ?? '', command.slice(1), {
    cwd: root,
    env,
    stdio: 'inherit',
  })
  const code = await new Promise<number | null>((resolve) => child.on('exit', resolve))
  if (code !== 0) throw new Error(`${command.join(' ')} exited with ${code}`)
}

async function waitFor(url: string): Promise<void> {
  for (let i = 0; i < 100; i++) {
    const ok = await globalThis
      .fetch(url)
      .then((response) => response.ok)
      .catch(() => false)
    if (ok) return
    await Bun.sleep(100)
  }
  throw new Error(`${url} did not answer`)
}
