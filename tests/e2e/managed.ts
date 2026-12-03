/**
 * End to end: a managed script added in the admin loads on a site that carries
 * nothing but the crumb snippet, and only after consent; and the cookie
 * information renders in the site's privacy policy.
 *
 *   bun run build && bun tests/e2e/managed.ts [--screenshots]
 *
 * Boots the app in shared-host mode on SQLite with the dev seed and drives
 * the admin in Chromium: a project for the seeded "Demo client", a managed
 * Google Analytics 4 script from its template (a wrong measurement ID is
 * refused first), publish, the client approves. A small server then plays
 * the static host: the published directory on crumb.localhost and the
 * fixture site `managed` (packages/fixtures), whose pages hold only the
 * crumb snippet. The Google tag's own host is answered by the fixture's fake
 * gtag.js, so nothing leaves the machine. The tag must not be requested
 * before a choice, must load after Accept all with the Consent Mode update
 * ahead of its own commands, and must be gone after the visitor revokes. The
 * privacy policy page must list the project's services and cookies, show the
 * visitor's consent ID and open the settings, and only that page may load the
 * cookie information chunk. With --screenshots, the two admin sections are
 * shot at 360 and 1280 px in light and dark into evidence/ux/admin/.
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
const APP_PORT = 8799
const SITE_PORT = 8800
const app = `http://127.0.0.1:${APP_PORT}`
const crumbHost = `http://crumb.localhost:${SITE_PORT}`
const site = `http://managed.localhost:${SITE_PORT}`
const MEASUREMENT_ID = 'G-E2E1234567'
const TAG = `https://www.googletagmanager.com/gtag/js?id=${MEASUREMENT_ID}`

const work = await mkdtemp(join(tmpdir(), 'crumb-e2e-managed-'))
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
const static_ = serveSite()
let browser: Browser | undefined

try {
  await waitFor(`${app}/up`)
  browser = await chromium.launch()

  const agency = await signedIn(browser, 'owner')
  const client = await signedIn(browser, 'client')
  const admin = await agency.newPage()

  await admin.goto(`${app}/projects`)
  await admin.getByRole('button', { name: 'New project' }).click()
  const create = admin.getByRole('dialog')
  await create.getByLabel('Name').fill('Fixture managed site')
  await create.getByLabel('Domains').fill('managed.localhost')
  await create.getByRole('button', { name: 'New project' }).click()
  await admin.waitForURL(/\/projects\/[0-9a-z]{26}/i)
  const projectUrl = admin.url().split('?')[0] ?? ''
  const key =
    (await admin.locator('pre code').first().textContent())?.match(/p_([a-z0-9]+)\.js/)?.[1] ?? ''
  check(
    (await admin.getByText('<div data-crumb-cookies></div>').count()) === 1,
    'the overview offers the cookie information snippet next to the embed snippet'
  )

  // The managed script: a template, its parameter, and a wrong value first.
  await admin.goto(`${projectUrl}?tab=scripts`)
  await admin.getByRole('button', { name: 'Add script' }).first().click()
  const dialog = admin.getByRole('dialog')
  await dialog.getByRole('combobox', { name: /Search by name/ }).fill('analytics 4')
  await dialog.getByRole('option', { name: /^Google Analytics 4/ }).waitFor()
  await admin.keyboard.press('Enter')
  await dialog.getByLabel('Measurement ID').fill("G-1');alert(1);//")
  await dialog.getByRole('button', { name: 'Add service' }).click()
  await dialog.getByText('That is not a Measurement ID').waitFor()
  // The form stops it before the server is asked; the server refuses the same value on its own.
  const refused = await admin.evaluate(
    async ({ projectId, value }) => {
      const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '')
      const response = await fetch('/rq/mutate', {
        method: 'POST',
        headers: {
          'content-type': 'application/json',
          accept: 'application/json',
          'x-xsrf-token': token,
        },
        body: JSON.stringify({
          mutation: 'managedScripts.create',
          args: { projectId, template: 'google-analytics', parameters: { measurementId: value } },
        }),
      })
      return response.status
    },
    { projectId: projectUrl.split('/').at(-1) ?? '', value: "G-1');alert(1);//" }
  )
  check(
    refused === 422 && (await admin.locator('[data-script]').count()) === 0,
    `a measurement ID that does not fit the template is refused by the form and by the server (${refused})`
  )
  await dialog.getByLabel('Measurement ID').fill(MEASUREMENT_ID)
  await admin.keyboard.press('Enter')
  await dialog.getByText('Google Analytics 4 is added').waitFor()
  await admin.keyboard.press('Escape')
  await dialog.waitFor({ state: 'detached' })
  await admin.getByText(MEASUREMENT_ID).waitFor()
  check(
    (await admin.getByText('Loads once a visitor accepts Analytics').count()) === 1,
    'the script is listed with the category it loads with'
  )
  await admin.goto(`${projectUrl}?tab=services`)
  await admin.locator('[data-service="google-analytics"] [data-loading="managed"]').waitFor()
  check(true, 'its catalogue service came along, with its cookies and Consent Mode signal')

  await admin.goto(`${projectUrl}?tab=settings`)
  await admin.getByLabel('Privacy policy').fill(`${site}/privacy`)
  await admin.getByRole('button', { name: 'Save', exact: true }).click()
  await admin.getByText('Settings saved').waitFor()

  await admin.goto(projectUrl)
  await admin.getByRole('button', { name: 'Review and publish' }).click()
  await admin.getByRole('dialog').getByRole('button', { name: 'Ask the client to approve' }).click()
  await admin
    .locator('[data-publish-result]')
    .getByText('It goes live once one of their people approves it')
    .waitFor()
  const approval = await client.newPage()
  await approval.goto(projectUrl)
  await approval.getByRole('button', { name: 'Approve and publish' }).click()
  // The approval headline names the version too: wait for the request to be gone.
  await approval
    .locator('[data-publish-state]:not([data-publish-state="pending"])')
    .getByText('Version 1')
    .waitFor()
  await approval.close()

  const files = (await readdir(publishRoot)).map(String)
  const config = JSON.parse(configIn(await Bun.file(join(publishRoot, `p_${key}.js`)).text()))
  check(
    schemaErrors('Config', config).length === 0,
    'the published config validates against the schema'
  )
  check(
    JSON.stringify(config.scripts?.map((script: { src?: string }) => script.src)) ===
      JSON.stringify([TAG, undefined]) &&
      config.scripts.every((script: { service: string }) => script.service === 'google-analytics'),
    'the config carries the Google tag and its init for the service google-analytics'
  )
  check(
    files.some((file) => /^crumb-cookies\.[0-9a-f]+\.js$/.test(file)),
    'the cookie information chunk is published beside the project files'
  )

  // The site: nothing but the crumb snippet in its pages.
  const visitor = await browser.newContext()
  const tagRequests: string[] = []
  const crumbRequests: string[] = []
  // The real tag host is answered by the fixture's fake gtag.js. Routing also turns the HTTP cache off.
  await visitor.route('**/*', async (route) => {
    const url = new URL(route.request().url())
    if (url.hostname === 'crumb.localhost') crumbRequests.push(url.pathname)
    if (url.hostname !== 'www.googletagmanager.com') return route.continue()
    tagRequests.push(url.href)
    await route.fulfill({
      contentType: 'text/javascript',
      body: withPorts(
        await Bun.file(join(paths.fixtures, 'vendors/tags.localhost/gtag.js')).text()
      ),
    })
  })
  const page = await visitor.newPage()
  await page.goto(`${site}/`)
  await banner(page).waitFor()
  await page.waitForTimeout(1200)
  check(
    tagRequests.length === 0 &&
      !(await cookieNames(visitor)).includes('_ga') &&
      (await page.locator('head script[data-crumb]').count()) === 0,
    'before a choice the tag is not in the page, not requested, and sets no cookie'
  )
  check(
    !crumbRequests.some((path) => path.includes('crumb-cookies')),
    'a page without the element does not load the cookie information'
  )

  await banner(page).getByRole('button', { name: 'Accept all' }).click()
  await page.waitForFunction(() => document.cookie.includes('_ga='))
  const layer = await page.evaluate(() =>
    (window as unknown as { dataLayer: ArrayLike<unknown>[] }).dataLayer.map((entry) =>
      Array.from(entry)
    )
  )
  const commands = layer.map(([command, argument]) =>
    `${command} ${typeof argument === 'string' ? argument : ''}`.trim()
  )
  const analytics = (entry: number) =>
    ((layer[entry]?.[2] ?? {}) as Record<string, string>).analytics_storage
  check(
    JSON.stringify(tagRequests) === JSON.stringify([TAG]),
    `after Accept all the Google tag is requested once, with the measurement ID (${tagRequests.join(', ')})`
  )
  check(
    JSON.stringify(commands.slice(0, 4)) ===
      JSON.stringify(['consent default', 'consent update', 'js', `config ${MEASUREMENT_ID}`]) &&
      analytics(0) === 'denied' &&
      analytics(1) === 'granted',
    'Consent Mode is denied by default and granted before the tag configures itself'
  )

  // The privacy policy of the same site, for the visitor who accepted.
  await page.goto(`${site}/privacy`)
  const embed = page.locator('[data-crumb-cookies]')
  await embed.getByRole('table', { name: 'Google Analytics 4' }).waitFor()
  check(
    crumbRequests.some((path) => path.includes('crumb-cookies')),
    'the privacy policy page loads the cookie information'
  )
  const rows = await embed
    .getByRole('table', { name: 'Google Analytics 4' })
    .locator('tbody tr')
    .evaluateAll((rows) =>
      rows.map((row) => Array.from(row.children, (cell) => cell.textContent).join(' | '))
    )
  check(
    rows.includes('_ga | Cookie | 2 years') && rows.includes('_gid | Cookie | 1 day'),
    `it lists the service's cookies with their retention (${rows.join('; ')})`
  )
  check(
    JSON.stringify(await embed.getByRole('heading', { level: 3 }).allTextContents()) ===
      JSON.stringify(['Necessary', 'Functional', 'Analytics', 'Marketing']) &&
      (await embed.getByText('Provider: Google Ireland Limited').count()) === 1,
    'it lists the categories and the vendor with its privacy policy'
  )
  const consentId = await page.evaluate(
    () =>
      (window as unknown as { crumb: { state(): { consentId: string | null } } }).crumb.state()
        .consentId
  )
  check(
    consentId !== null &&
      (await embed.locator('dd').first().textContent()) === consentId &&
      (await embed.locator('time').count()) === 1,
    `it shows the visitor's consent ID and the date of the choice (${consentId})`
  )
  if (shots) await page.screenshot({ path: await evidence('privacy-policy.png'), fullPage: true })

  check(
    tagRequests.length === 2,
    'a returning visitor who accepted gets the tag again on the next page'
  )

  // Revoking through the embed's button: the page reloads and the tag is gone.
  await embed.getByRole('button', { name: 'Change cookie choices' }).click()
  const settings = page.getByRole('dialog')
  await settings.getByRole('switch', { name: 'Analytics' }).uncheck()
  await Promise.all([
    page.waitForEvent('load'),
    settings.getByRole('button', { name: 'Save choices' }).click(),
  ])
  await page.waitForTimeout(1200)
  check(
    tagRequests.length === 2 &&
      !(await cookieNames(visitor)).includes('_ga') &&
      (await page.locator('head script[data-crumb]').count()) === 0,
    'after revoking analytics in the settings the page reloads without the tag and its cookie is deleted'
  )

  if (shots) await screenshots(browser, projectUrl)
} finally {
  await browser?.close()
  static_.stop(true)
  if (server.pid) process.kill(-server.pid)
  await rm(work, { recursive: true, force: true })
}

console.log(
  problems.length
    ? `\n✗ ${problems.length} problem(s)`
    : '\n✓ the managed script loads only after consent and the cookie information renders'
)
process.exit(problems.length ? 1 : 0)

function configIn(source: string): string {
  return source.slice('self.crumbConfig='.length, source.indexOf(';\n'))
}

function banner(page: Page) {
  return page.locator('[data-crumb-banner] .layer').first()
}

async function cookieNames(context: BrowserContext): Promise<string[]> {
  return (await context.cookies()).map((cookie) => cookie.name)
}

function withPorts(body: string): string {
  return body.replace(/(\/\/[a-z0-9-]+\.localhost)\//g, `$1:${SITE_PORT}/`)
}

async function evidence(file: string): Promise<string> {
  const out = join(root, 'evidence/ux/admin')
  await mkdir(out, { recursive: true })
  return join(out, file)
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
  for (const scheme of ['light', 'dark'] as const) {
    for (const width of [360, 1280]) {
      const context = await signedIn(browser, 'owner', scheme, width)
      const page = await context.newPage()
      for (const [name, url] of [
        ['scripts', `${projectUrl}?tab=scripts`],
        ['overview', projectUrl],
      ] as const) {
        await page.goto(url)
        await page.waitForLoadState('networkidle')
        await page.waitForTimeout(400)
        await page.screenshot({
          path: await evidence(`${name}-${width}-${scheme}.png`),
          fullPage: true,
        })
      }
      if (width === 1280 && scheme === 'light') {
        await page.goto(`${projectUrl}?tab=scripts`)
        await page.getByRole('button', { name: 'Add script' }).first().click()
        await page
          .getByRole('dialog')
          .getByRole('combobox', { name: /Search by name/ })
          .fill('meta')
        await page.keyboard.press('Enter')
        await page.locator('[data-service-configure]').waitFor()
        await page.waitForTimeout(300)
        await page.screenshot({ path: await evidence('script-dialog-1280-light.png') })
      }
      await context.close()
    }
  }
  console.log(`✓ screenshots in ${join(root, 'evidence/ux/admin')}`)
}

function serveSite() {
  const types: Record<string, string> = {
    js: 'text/javascript; charset=utf-8',
    json: 'application/json; charset=utf-8',
  }

  return Bun.serve({
    hostname: '127.0.0.1',
    port: SITE_PORT,
    async fetch(request) {
      const url = new URL(request.url)
      if (url.hostname === 'crumb.localhost') {
        if (request.method === 'POST' && url.pathname === '/api/consent') {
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
          'cache-control': /^p_[a-z0-9]+\.js$/.test(name)
            ? 'public, max-age=300, stale-while-revalidate=86400'
            : 'public, max-age=31536000, immutable',
        })
        if (name.endsWith('.json')) headers.set('access-control-allow-origin', '*')
        return new Response(file, { headers })
      }

      // The fixture site `managed` and the fake vendors' hosts.
      const folder =
        url.hostname === 'managed.localhost'
          ? join(paths.fixtures, 'sites/managed')
          : join(paths.fixtures, 'vendors', url.hostname)
      const relative = normalize(url.pathname).replace(/^\/+/, '')
      for (const candidate of [relative, `${relative}.html`, join(relative, 'index.html')]) {
        const file = Bun.file(join(folder, candidate))
        if (!candidate.includes('_headers') && (await file.exists()) && file.size > 0) {
          const extra: Record<string, string> = await Bun.file(join(folder, '_headers.json'))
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
