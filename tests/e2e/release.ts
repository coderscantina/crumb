/**
 * End to end on one install, the way a self-hoster meets crumb:
 *
 *   bun run build && bun tests/e2e/release.ts [--mode shared|full] [--app <dir>]
 *
 * Installs a fresh copy (kit:setup, optimize) with no dev seed, then in
 * Chromium: the first account signs up and owns a new team, adds a client
 * that approves before publish, invites the client's person, creates a
 * project with GA4 and the Meta pixel, and asks to publish. The client's
 * person accepts the invite from the mail and approves. Two visitors on the
 * fixture shop accept and reject; their beacons reach the consent route. The
 * scanner worker CLI scans the shop with an installation token from
 * `scanner:install`, and the owner exports the client's records as CSV and
 * PDF, which must hold both choices with the truncated network.
 *
 * --mode shared (the default): CRUMB_MODE=shared, PHP's built-in server for
 * PHP-FPM, Redis pointed at a closed port, and `schedule:run` as the only
 * background worker: the invite mail must wait until it runs.
 * --mode full: CRUMB_MODE=full with a private redis-server on a free port,
 * Horizon and Reverb started from artisan, and a second admin window that
 * must see a new client without reloading. Octane needs FrankenPHP, Swoole or
 * RoadRunner; without one, PHP's built-in server serves the app here.
 *
 * --app runs a copy elsewhere, such as a clean clone with `composer install
 * --no-dev` and built assets (the shared-host guide check). The database is
 * SQLite in a temp directory unless E2E_DB_CONNECTION and E2E_DB_* name a
 * MySQL or MariaDB database it may wipe.
 */
import { type ChildProcess, spawn, spawnSync } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { mkdir, mkdtemp, readdir, rm } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join, normalize, resolve } from 'node:path'

import { type Browser, type BrowserContext, chromium, type Download, type Page } from 'playwright'

import { paths } from '../../packages/fixtures/src/paths.ts'
import { schemaErrors } from '../../packages/fixtures/src/schema.ts'

const repo = new URL('../../', import.meta.url).pathname
const option = (name: string) => {
  const index = process.argv.indexOf(`--${name}`)
  return index > 0 ? process.argv[index + 1] : undefined
}
const mode = option('mode') === 'full' ? 'full' : 'shared'
const root = resolve(option('app') ?? repo)

const APP_PORT = await freePort()
const SITE_PORT = await freePort()
const app = `http://127.0.0.1:${APP_PORT}`
const crumbHost = `http://crumb.localhost:${SITE_PORT}`
const shop = `http://shop.localhost:${SITE_PORT}/`
const owner = { name: 'Agency Owner', email: 'owner@agency.test', password: 'release-check-1' }
const person = { name: 'Client Person', email: 'person@client.test', password: 'release-check-2' }

const work = await mkdtemp(join(tmpdir(), `crumb-e2e-release-${mode}-`))
const storage = join(work, 'storage')
const publishRoot = join(work, 'published')
const log = join(storage, 'logs/laravel.log')
for (const dir of [
  'logs',
  'app/public',
  'app/private',
  'framework/cache/data',
  'framework/sessions',
  'framework/views',
]) {
  await mkdir(join(storage, dir), { recursive: true })
}
await mkdir(join(work, 'cache'))
await mkdir(publishRoot)
await Bun.write(log, '')

const database = process.env.E2E_DB_CONNECTION
  ? {
      DB_CONNECTION: process.env.E2E_DB_CONNECTION,
      DB_HOST: process.env.E2E_DB_HOST ?? '127.0.0.1',
      DB_PORT: process.env.E2E_DB_PORT ?? '3306',
      DB_DATABASE: process.env.E2E_DB_DATABASE ?? 'crumb_release',
      DB_USERNAME: process.env.E2E_DB_USERNAME ?? 'root',
      DB_PASSWORD: process.env.E2E_DB_PASSWORD ?? '',
    }
  : { DB_CONNECTION: 'sqlite', DB_DATABASE: join(work, 'db.sqlite') }
if (database.DB_CONNECTION === 'sqlite') await Bun.write(database.DB_DATABASE, '')

const REDIS_PORT = mode === 'full' ? await freePort() : 1
const REVERB_PORT = await freePort()
const env: Record<string, string> = {
  ...(process.env as Record<string, string>),
  APP_NAME: 'crumb',
  APP_ENV: 'production',
  APP_DEBUG: 'false',
  APP_KEY: `base64:${randomBytes(32).toString('base64')}`,
  APP_URL: app,
  CRUMB_MODE: mode,
  ...database,
  // Shared mode must never reach Redis: port 1 makes any attempt fail loudly.
  REDIS_HOST: '127.0.0.1',
  REDIS_PORT: String(REDIS_PORT),
  REDIS_CLIENT: 'predis',
  MAIL_MAILER: 'log',
  MAIL_FROM_ADDRESS: 'crumb@agency.test',
  LOG_CHANNEL: 'single',
  LOG_LEVEL: 'debug',
  LARAVEL_STORAGE_PATH: storage,
  APP_CONFIG_CACHE: join(work, 'cache/config.php'),
  APP_ROUTES_CACHE: join(work, 'cache/routes.php'),
  APP_EVENTS_CACHE: join(work, 'cache/events.php'),
  APP_SERVICES_CACHE: join(work, 'cache/services.php'),
  APP_PACKAGES_CACHE: join(work, 'cache/packages.php'),
  CRUMB_PUBLISH_ROOT: publishRoot,
  CRUMB_PUBLISH_URL: crumbHost,
  CRUMB_CONSENT_ENDPOINT: `${app}/api/consent`,
  ...(mode === 'full'
    ? {
        REVERB_APP_ID: 'crumb',
        REVERB_APP_KEY: 'release-key',
        REVERB_APP_SECRET: 'release-secret',
        REVERB_HOST: '127.0.0.1',
        REVERB_PORT: String(REVERB_PORT),
        REVERB_SERVER_PORT: String(REVERB_PORT),
        REVERB_SCHEME: 'http',
      }
    : {}),
  PHP_CLI_SERVER_WORKERS: database.DB_CONNECTION === 'sqlite' ? '1' : '4',
}

const problems: string[] = []
const check = (ok: boolean, what: string) => {
  console.log(`${ok ? '✓' : '✗'} ${what}`)
  if (!ok) problems.push(what)
}

const processes: ChildProcess[] = []
const site = serveSite()
let browser: Browser | undefined

try {
  if (mode === 'full') {
    processes.push(
      background('redis-server', [
        '--port',
        String(REDIS_PORT),
        '--bind',
        '127.0.0.1',
        '--save',
        '',
        '--appendonly',
        'no',
      ])
    )
    await until(
      () =>
        spawnSync('redis-cli', ['-p', String(REDIS_PORT), 'ping'])
          .stdout?.toString()
          .trim() === 'PONG',
      'redis answers'
    )
  }

  // The install the guides prescribe: setup, then cached config and routes.
  await artisan('db:wipe', '--force')
  await artisan('kit:setup', '--force')
  await artisan('optimize')
  const drivers = await tinker(
    'echo implode(",", [config("cache.default"), config("queue.default"), config("session.driver"), config("reactive.registry"), config("broadcasting.default")]);'
  )
  check(
    drivers ===
      (mode === 'shared'
        ? 'database,database,database,database,null'
        : 'redis,redis,redis,redis,reverb'),
    `CRUMB_MODE=${mode} picks cache, queue, sessions, registry and broadcaster (${drivers})`
  )

  processes.push(
    background(
      'php',
      [
        '-S',
        `127.0.0.1:${APP_PORT}`,
        '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
      ],
      join(root, 'public')
    )
  )
  if (mode === 'full') {
    processes.push(background('php', ['artisan', 'horizon']))
    processes.push(
      background('php', ['artisan', 'reverb:start', '--host=127.0.0.1', `--port=${REVERB_PORT}`])
    )
  }
  await until(() => ok(`${app}/up`), `${app}/up answers`)
  browser = await chromium.launch()

  // A fresh install: the first account signs up and owns a new team.
  const agency = await context(browser)
  const admin = await agency.newPage()
  await admin.goto(`${app}/register`)
  await admin.locator('#name').fill(owner.name)
  await admin.locator('#email').fill(owner.email)
  await admin.locator('#password').fill(owner.password)
  await admin.locator('#password_confirmation').fill(owner.password)
  const signedUp = await logSize()
  await admin.getByRole('button', { name: 'Create account' }).click()
  await admin.waitForURL(`${app}/verify-email`)
  // Verification mail goes out with the request, not through the queue.
  const verify = await mailedLink(signedUp, /\/auth\/email\/verify\/[^\s"<>]+/)
  await admin.goto(`${app}${verify}`)
  await admin.goto(`${app}/`)
  await admin.waitForURL(`${app}/`)
  const me = await admin.evaluate(async () => (await fetch('/auth/me')).json())
  check(
    me?.user?.role === 'owner' && typeof me?.team?.id === 'string',
    `the first account signs up as owner of its own team (${me?.team?.name})`
  )
  const shell = await (await fetch(`${app}/`)).text()
  check(
    mode === 'shared'
      ? shell.includes('"realtime":false')
      : shell.includes('"realtime":true') && shell.includes(String(REVERB_PORT)),
    mode === 'shared'
      ? 'the SPA shell has realtime off, so the admin polls'
      : 'the SPA shell connects to Reverb'
  )

  // A second window of the same owner, to tell a push from a poll.
  const watcher = mode === 'full' ? await agency.newPage() : undefined
  await watcher?.goto(`${app}/clients`)
  await watcher?.getByText('No clients yet.').waitFor()

  await admin.goto(`${app}/clients`)
  await admin.getByRole('button', { name: 'Add client' }).click()
  const clientDialog = admin.getByRole('dialog')
  await clientDialog.getByLabel('Name').fill('Fixture client')
  await clientDialog.getByText('Approve before publish').click()
  await clientDialog.getByRole('button', { name: 'Add client' }).click()
  await clientDialog.waitFor({ state: 'detached' })
  await admin.getByRole('cell', { name: 'Fixture client' }).waitFor()
  if (watcher) {
    const pushed = await watcher
      .getByRole('cell', { name: 'Fixture client' })
      .waitFor({ timeout: 10_000 })
      .then(() => true)
      .catch(() => false)
    check(pushed, 'a second admin window shows the new client within 10 s, without polling (30 s)')
    await watcher.close()
  }

  await admin.getByRole('button', { name: 'Open Fixture client' }).click()
  const inviteDialog = admin.getByRole('dialog')
  const invited = await logSize()
  await inviteDialog.getByLabel('Invite by email').fill(person.email)
  await inviteDialog.getByRole('button', { name: 'Send invite' }).click()
  await admin.getByText('Invite sent').waitFor()
  const invite = await mailedLink(invited, /\/invites\/[0-9A-Za-z]+\?token=[0-9A-Za-z]+/)
  const client = await context(browser)
  const accepting = await client.newPage()
  await accepting.goto(`${app}${invite}`)
  await accepting.locator('#name').fill(person.name)
  await accepting.locator('#password').fill(person.password)
  await accepting.locator('#password_confirmation').fill(person.password)
  await accepting.getByRole('button', { name: 'Accept invitation' }).click()
  await accepting.waitForURL(`${app}/`)
  const clientMe = await accepting.evaluate(async () => (await fetch('/auth/me')).json())
  check(
    clientMe?.client?.name === 'Fixture client' && clientMe?.team?.id === me?.team?.id,
    "the client's person joins the team through the mailed invite"
  )
  await accepting.close()

  // A project with GA4 only: the shop's late Meta pixel is not covered yet.
  await admin.goto(`${app}/projects`)
  await admin.getByRole('button', { name: 'New project' }).click()
  const create = admin.getByRole('dialog')
  await create.getByLabel('Name').fill('Fixture shop')
  await create.getByLabel('Domains').fill('shop.localhost')
  await create.getByRole('button', { name: 'New project' }).click()
  await admin.waitForURL(/\/projects\/[0-9a-z]{26}/i)
  const projectUrl = admin.url().split('?')[0] ?? ''
  const projectId = projectUrl.split('/').pop() ?? ''
  const key =
    (await admin.locator('pre code').first().textContent())?.match(/p_([a-z0-9]+)\.js/)?.[1] ?? ''
  await addFromCatalogue(admin, projectUrl, 'Google Analytics 4', 'ga4', 'tags.localhost')
  await admin.goto(`${projectUrl}/settings`)
  await admin.getByLabel('Privacy policy').fill(`${crumbHost}/privacy`)
  await admin.getByRole('button', { name: 'Save', exact: true }).click()
  await admin.getByText('Settings saved').waitFor()

  await admin.goto(projectUrl)
  await admin.getByRole('button', { name: 'Review and publish' }).click()
  await admin.getByRole('dialog').getByRole('button', { name: 'Ask the client to approve' }).click()
  await admin
    .locator('[data-publish-result]')
    .getByText('It goes live once one of their people approves it')
    .waitFor()
  check(
    (await readdir(publishRoot)).length === 0,
    'nothing is published before the client approves'
  )
  await approve(client, projectUrl, 1)
  check(
    await published(key, 1),
    `the client's approval publishes version 1 of ${key}, a valid config`
  )

  // The worker scans the shop and finds the pixel firing before consent.
  const installation = JSON.parse(await artisan('scanner:install', 'release', '--json')) as {
    token: string
    secret: string
  }
  await admin.goto(`${projectUrl}/scans`)
  await admin.getByRole('button', { name: 'Edit' }).click()
  const scanDialog = admin.getByRole('dialog')
  await scanDialog.getByLabel('Start URLs').fill(`${shop}\n${shop}product`)
  await scanDialog.getByRole('button', { name: 'Save' }).click()
  await scanDialog.waitFor({ state: 'detached' })
  const alerted = await logSize()
  const first = await scan(admin, projectUrl, installation)
  if (!first.includes('2 things set before consent')) console.log(first.slice(0, 1500))
  check(
    first.includes('2 things set before consent') && first.includes('pixel.localhost'),
    'the first scan flags the late Meta pixel and its cookie before consent'
  )
  if (mode === 'shared') {
    await Bun.sleep(1500)
    check(
      !(await mailSince(alerted)).includes(`/projects/${projectId}/scans`),
      'the violation alert waits in the database queue'
    )
    await artisan('schedule:run')
  }
  await mailedLink(alerted, new RegExp(`/projects/${projectId}/scans`))
  check(
    true,
    mode === 'shared'
      ? 'one schedule:run drained the queue and mailed the alert'
      : 'Horizon mailed the alert from the Redis queue'
  )

  // The agency adds the pixel, the client approves version 2.
  await addFromCatalogue(admin, projectUrl, 'Meta Pixel', 'meta-pixel', 'pixel.localhost')
  await admin.goto(projectUrl)
  await admin.getByRole('button', { name: 'Review and publish' }).click()
  await admin.getByRole('dialog').getByRole('button', { name: 'Ask the client to approve' }).click()
  await admin
    .locator('[data-publish-result]')
    .getByText('It goes live once one of their people approves it')
    .waitFor()
  await approve(client, projectUrl, 2)
  check(await published(key, 2), 'version 2 with the pixel is published and valid')

  // Visitors: nothing runs before a choice, every choice becomes a record.
  const accepted = await choose(browser, 'Accept all')
  const rejected = await choose(browser, 'Reject all')
  check(
    accepted.before.length === 0 && rejected.before.length === 0,
    'before a choice neither GA4 nor the late pixel loads'
  )
  check(
    accepted.cookies.includes('_ga') &&
      accepted.cookies.includes('_fbp') &&
      !rejected.cookies.includes('_ga') &&
      !rejected.cookies.includes('_fbp'),
    'Accept all runs both tags, Reject all neither'
  )
  check(
    accepted.status === 204 && rejected.status === 204 && !accepted.setsCookie,
    `the consent route answers 204 and sets no cookie (${accepted.status}, ${rejected.status})`
  )

  const second = await scan(admin, projectUrl, installation)
  if (!second.includes('Nothing set before consent')) console.log(second.slice(0, 1500))
  check(
    second.includes('Nothing set before consent') && /Covered by a service \([1-9]/.test(second),
    'the second scan is clean: every finding is covered by the two services'
  )

  // The agency exports the client's records.
  await admin.goto(`${app}/consent`)
  await admin.getByRole('combobox', { name: 'Client' }).click()
  await admin.getByRole('option', { name: 'Fixture client' }).click()
  const csv = await Bun.file(await (await exported(admin, 'CSV')).path()).text()
  const [header = [], ...rows] = csv.replace('﻿', '').trim().split(/\r?\n/).map(csvLine)
  // By name, not position: the export gains columns (the Additional Consent string came after 10).
  const network = header.indexOf('Network')
  const browserFamily = header.indexOf('Browser')
  check(
    rows.length === 2 &&
      rows[0]?.[1] === accepted.consentId &&
      rows[1]?.[1] === rejected.consentId &&
      rows.every((row) => row[network] === '127.0.0.0' && row[browserFamily] === 'Chrome'),
    `the CSV holds the two choices and nothing from the scan, with the /24 network and the browser family (${rows.length} rows)`
  )
  const pdf = await (await exported(admin, 'PDF')).path()
  const text = spawnSync('pdftotext', ['-raw', pdf, '-'], { encoding: 'utf8' })
  const flat = (text.stdout ?? '').replace(/\s+/g, '')
  check(
    text.status === 0 && flat.includes(accepted.consentId) && flat.includes(rejected.consentId),
    'the PDF lists both consent IDs'
  )

  const logged = await Bun.file(log).text()
  check(!/\.(ERROR|CRITICAL|ALERT|EMERGENCY):/.test(logged), 'the log holds no error')
  if (mode === 'shared') {
    check(!/redis|predis|Connection refused/i.test(logged), 'nothing tried to reach Redis')
  }
  if (problems.length)
    console.log(
      logged
        .split('\n')
        .filter((l) => /ERROR/.test(l))
        .slice(-5)
        .join('\n')
    )
} finally {
  await browser?.close()
  site.stop(true)
  // Horizon's workers run in their own process groups; the master stops them on terminate.
  if (mode === 'full') spawnSync('php', ['artisan', 'horizon:terminate'], { cwd: root, env })
  await Bun.sleep(mode === 'full' ? 4000 : 0)
  for (const child of processes.reverse()) if (child.pid) process.kill(-child.pid)
  // optimize writes the reactive name cache into the app's bootstrap/cache.
  spawnSync('php', ['artisan', 'optimize:clear'], { cwd: root, env })
  await rm(work, { recursive: true, force: true })
}

console.log(
  problems.length
    ? `\n✗ ${problems.length} problem(s)`
    : `\n✓ release end to end green in ${mode} mode`
)
process.exit(problems.length ? 1 : 0)

/** The client's person approves the waiting publish. */
async function approve(client: BrowserContext, projectUrl: string, version: number): Promise<void> {
  const page = await client.newPage()
  await page.goto(projectUrl)
  await page.getByRole('button', { name: 'Approve and publish' }).click()
  // The approval headline names the version too: wait for the request to be gone.
  await page
    .locator('[data-publish-state]:not([data-publish-state="pending"])')
    .getByText(`Version ${version}`)
    .waitFor()
  await page.close()
}

/** Whether the pointer serves this version of the project with a config that validates. */
async function published(key: string, version: number): Promise<boolean> {
  const pointer = await (await fetch(`${crumbHost}/p_${key}.js`)).text()
  const config = JSON.parse(pointer.match(/self\.crumbConfig=(\{.*?\});/s)?.[1] ?? '{}')
  return (
    config.project === key &&
    config.version === version &&
    schemaErrors('Config', config).length === 0
  )
}

/** Scan now, let the worker CLI drain the job, and return the Scans tab's text. */
async function scan(
  page: Page,
  projectUrl: string,
  installation: { token: string; secret: string }
): Promise<string> {
  await page.goto(`${projectUrl}/scans`)
  await page.getByRole('button', { name: 'Scan now' }).click()
  await page.getByText('Waiting for a scanner worker to pick it up.').waitFor()
  // Not spawnSync: the fixture site the worker loads is served from this process.
  const worker = spawn('bun', [join(repo, 'packages/scanner/src/cli.ts'), '--once'], {
    cwd: repo,
    env: {
      ...env,
      CRUMB_URL: app,
      CRUMB_SCANNER_TOKEN: installation.token,
      CRUMB_SCANNER_SECRET: installation.secret,
    },
    stdio: 'inherit',
  })
  const code = await new Promise<number | null>((done) => worker.on('exit', done))
  check(code === 0, `the worker CLI ran the scan (exit ${code})`)
  await page.reload()
  await page.getByText('Waiting for a scanner worker').waitFor({ state: 'detached' })
  await page.waitForTimeout(500)
  return (await page.locator('main').textContent()) ?? ''
}

/** A fresh visitor on the shop who clicks one banner button. */
async function choose(browser: Browser, button: 'Accept all' | 'Reject all') {
  const visitor = await browser.newContext()
  const page = await visitor.newPage()
  const vendors: string[] = []
  page.on('request', (request) => {
    const host = new URL(request.url()).hostname
    if (host === 'tags.localhost' || host === 'pixel.localhost') vendors.push(host)
  })
  const beacon = page.waitForResponse(
    (response) => response.url() === `${app}/api/consent` && response.request().method() === 'POST'
  )
  await page.goto(shop)
  const layer = page.locator('[data-crumb-banner] .layer').first()
  await layer.waitFor()
  await page.waitForTimeout(1200)
  const before = [...vendors]
  await layer.getByRole('button', { name: button }).click()
  const response = await beacon
  await page.waitForTimeout(1200)
  const cookies = await visitor.cookies()
  const state = cookies.find((cookie) => cookie.name === 'crumb')?.value ?? ''
  const result = {
    consentId: decodeURIComponent(state).split('.')[0] ?? '',
    status: response.status(),
    setsCookie: 'set-cookie' in (await response.allHeaders()),
    before,
    cookies: cookies.map((cookie) => cookie.name),
  }
  await visitor.close()
  return result
}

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
  await dialog.getByRole('option', { name: new RegExp(`^${name}`) }).click()
  await dialog.getByRole('button', { name: 'Change details' }).click()
  await dialog.getByLabel('Key').fill(key)
  // The fake vendors live on *.localhost hosts instead of the real ones.
  await dialog.getByLabel('Hosts').fill(host)
  await dialog.getByRole('button', { name: 'Add service' }).click()
  await dialog.waitFor({ state: 'detached' })
  await page.locator(`[data-service="${key}"]`).waitFor()
}

async function exported(page: Page, format: 'CSV' | 'PDF'): Promise<Download> {
  const download = page.waitForEvent('download')
  await page.getByRole('button', { name: 'Export' }).first().click()
  await page.getByRole('menuitem', { name: format }).click()
  return download
}

/** One CSV line as fputcsv writes it: fields quoted when needed, quotes doubled. */
function csvLine(line: string): string[] {
  return [...line.matchAll(/(?:^|,)(?:"((?:[^"]|"")*)"|([^,]*))/g)].map((match) =>
    match[1] !== undefined ? match[1].replaceAll('""', '"') : (match[2] ?? '')
  )
}

function context(browser: Browser): Promise<BrowserContext> {
  return browser.newContext({
    viewport: { width: 1280, height: 1000 },
    locale: 'en-GB',
    acceptDownloads: true,
  })
}

/** The published directory as public/crumb/.htaccess serves it, the fixture shop and its vendors. */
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
        const file = Bun.file(join(publishRoot, normalize(url.pathname).replace(/^\/+/, '')))
        if (!(await file.exists())) return new Response('not found', { status: 404 })
        const name = url.pathname.split('/').pop() ?? ''
        const headers = new Headers({
          'content-type': types[name.split('.').pop() ?? ''] ?? 'application/octet-stream',
        })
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
          const key =
            (await readdir(publishRoot)).find((f) => /^p_[a-z0-9]+\.js$/.test(f))?.slice(2, -3) ??
            'none'
          const body = withPorts((await file.text()).replaceAll('{{project}}', key))
          return new Response(body, { headers: { 'content-type': file.type } })
        }
      }
      return new Response('not found', { status: 404 })
    },
  })
}

async function logSize(): Promise<number> {
  return (await Bun.file(log).text()).length
}

async function mailSince(offset: number): Promise<string> {
  // The log mailer writes the raw message: quoted-printable, HTML escaped.
  return (await Bun.file(log).text())
    .slice(offset)
    .replace(/=\r?\n/g, '')
    .replaceAll('=3D', '=')
    .replaceAll('&amp;', '&')
}

/** The first link matching the pattern in a mail logged after the offset. */
async function mailedLink(offset: number, pattern: RegExp): Promise<string> {
  return until(async () => (await mailSince(offset)).match(pattern)?.[0], `a mail with ${pattern}`)
}

function background(command: string, args: string[], cwd = root): ChildProcess {
  return spawn(command, args, { cwd, env, stdio: 'ignore', detached: true })
}

async function artisan(...args: string[]): Promise<string> {
  const child = spawnSync('php', ['artisan', ...args, '--no-interaction'], {
    cwd: root,
    env,
    encoding: 'utf8',
  })
  if (child.status !== 0) {
    throw new Error(
      `artisan ${args.join(' ')} exited with ${child.status}: ${child.stderr}${child.stdout}`
    )
  }
  return child.stdout
}

async function tinker(code: string): Promise<string> {
  return (await artisan('tinker', '--execute', code)).trim().split('\n').at(-1) ?? ''
}

async function ok(url: string): Promise<boolean> {
  return fetch(url)
    .then((response) => response.ok)
    .catch(() => false)
}

/** Polls until the probe gives a truthy value, for up to 20 s. */
async function until<T>(probe: () => T | Promise<T>, what: string): Promise<NonNullable<T>> {
  for (let i = 0; i < 200; i++) {
    const value = await probe()
    if (value) return value
    await Bun.sleep(100)
  }
  throw new Error(`timed out: ${what}`)
}

async function freePort(): Promise<number> {
  const probe = Bun.listen({ hostname: '127.0.0.1', port: 0, socket: { data() {} } })
  const port = probe.port
  probe.stop(true)
  return port
}
