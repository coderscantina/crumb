/**
 * End to end: a visitor's choice on a fixture site becomes a consent record.
 *
 *   bun run build && bun tests/e2e/consent.ts [--screenshots]
 *
 * Boots the app in shared-host mode on SQLite with the dev seed, publishes a
 * project for the seeded "Demo client" through the admin (the client
 * approves), and serves the published files next to the fixture shop the way
 * public/crumb/.htaccess does. The project's endpoint is the app itself, so
 * the real runtime sends its beacons to the real consent route. Two visitors
 * choose in Chromium; each choice must become a record with the network
 * instead of the address, the browser family, and no cookie from the
 * endpoint. The admin then finds the first visitor's consent ID, shows the
 * project's statistics once the rollup has counted them, and downloads the
 * client's records as CSV and PDF, which must match the stored rows. A third
 * visitor clicks Always allow on a YouTube placeholder, which must become a
 * record of that one service. With --screenshots, the new admin pages are
 * shot at 360 and 1280 px in light and dark into evidence/m05/.
 */
import { Database } from 'bun:sqlite'
import { type ChildProcess, spawn, spawnSync } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { mkdir, mkdtemp, readdir, rm } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join, normalize } from 'node:path'

import { type Browser, type BrowserContext, chromium, type Download, type Page } from 'playwright'

import { paths } from '../../packages/fixtures/src/paths.ts'

const root = new URL('../../', import.meta.url).pathname
const shots = process.argv.includes('--screenshots')
const APP_PORT = 8793
const SITE_PORT = 8794
const app = `http://127.0.0.1:${APP_PORT}`
const crumbHost = `http://crumb.localhost:${SITE_PORT}`
const shop = `http://shop.localhost:${SITE_PORT}/`

const work = await mkdtemp(join(tmpdir(), 'crumb-e2e-consent-'))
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
  CRUMB_CONSENT_ENDPOINT: `${app}/api/consent`,
  PHP_CLI_SERVER_WORKERS: '1',
}

type StoredRecord = {
  consent_id: string
  config_version: number
  choices: string
  services: string | null
  mode: string
  region: string | null
  gpc: number
  tc_string: string | null
  ac_string: string | null
  ip: string | null
  browser: string
  variant: string | null
  created_at: string
}

const problems: string[] = []
const check = (ok: boolean, what: string) => {
  console.log(`${ok ? '✓' : '✗'} ${what}`)
  if (!ok) problems.push(what)
}

await Bun.write(env.DB_DATABASE, '')
await run(['php', 'artisan', 'migrate:fresh', '--seed', '--force'])
const server = spawn(
  'php',
  [
    '-S',
    `127.0.0.1:${APP_PORT}`,
    '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
  ],
  { cwd: join(root, 'public'), env, stdio: 'ignore', detached: true }
)
const site = serveSite()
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
  await create.getByLabel('Name').fill('Fixture shop')
  await create.getByLabel('Domains').fill('shop.localhost')
  await create.getByRole('button', { name: 'New project' }).click()
  await admin.waitForURL(/\/projects\/[0-9a-z]{26}/i)
  const projectUrl = admin.url().split('?')[0] ?? ''

  await admin.goto(`${projectUrl}/services`)
  await admin.getByRole('button', { name: 'Add service' }).first().click()
  const dialog = admin.getByRole('dialog')
  // Picked from the catalogue, then its details changed: the fixture site marks its tags with its own key.
  await dialog.getByRole('combobox', { name: /Search by name/ }).fill('Google Analytics 4')
  await dialog.getByRole('option', { name: /^Google Analytics 4/ }).click()
  await dialog.getByRole('button', { name: 'Change details' }).click()
  await dialog.getByLabel('Key').fill('ga4')
  await dialog.getByLabel('Hosts').fill('tags.localhost')
  await dialog.getByRole('button', { name: 'Add service' }).click()
  await dialog.waitFor({ state: 'detached' })
  // YouTube for the placeholder on the shop's unmarked embed, matched by the fixture video host.
  await admin.getByRole('button', { name: 'Add service' }).first().click()
  await dialog.getByRole('combobox', { name: /Search by name/ }).fill('YouTube')
  await dialog.getByRole('option', { name: /^YouTube(?! \(privacy)/ }).click()
  await dialog.getByRole('button', { name: 'Change details' }).click()
  await dialog.getByLabel('Hosts').fill('video.localhost')
  await dialog.getByRole('button', { name: 'Add service' }).click()
  await dialog.waitFor({ state: 'detached' })
  // A second marketing service, so allowing YouTube is not allowing all of marketing.
  await admin.getByRole('button', { name: 'Add service' }).first().click()
  await dialog.getByRole('combobox', { name: /Search by name/ }).fill('X embeds')
  await dialog.getByRole('option', { name: /^X embeds/ }).click()
  await dialog.getByRole('button', { name: 'Add service' }).click()
  await dialog.getByText('X embeds is added').waitFor()
  await admin.keyboard.press('Escape')
  await dialog.waitFor({ state: 'detached' })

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
  const approving = await client.newPage()
  await approving.goto(projectUrl)
  await approving.getByRole('button', { name: 'Approve and publish' }).click()
  // The approval headline names the version too: wait for the request to be gone.
  await approving
    .locator('[data-publish-state]:not([data-publish-state="pending"])')
    .getByText('Version 1')
    .waitFor()
  await approving.close()

  // Acceptance 1: a choice on the fixture shop becomes a record.
  const accepted = await choose(browser, 'Accept all')
  const rejected = await choose(browser, 'Reject all')

  const db = new Database(env.DB_DATABASE, { readonly: true })
  const stored = db
    .query<StoredRecord, []>(
      'select consent_id, config_version, choices, services, mode, region, gpc, tc_string, ac_string, ip, browser, variant, created_at from consent_records order by id'
    )
    .all()
  const columns = db
    .query<{ name: string }, []>("select name from pragma_table_info('consent_records')")
    .all()
    .map((column) => column.name)
  db.close()

  check(
    stored.length === 2 &&
      stored[0]?.consent_id === accepted.consentId &&
      stored[1]?.consent_id === rejected.consentId,
    `each choice is one record under the visitor's consent ID (${stored.length} records)`
  )
  check(
    stored.every((record) => record.ip === '127.0.0.0'),
    `the record holds the /24 network, not the address (${stored.map((r) => r.ip).join(', ')})`
  )
  check(
    stored.every((record) => record.browser === 'Chrome') &&
      !columns.some((column) => /agent|ua$/i.test(column)),
    'the record holds the browser family and has no user agent column'
  )
  check(
    JSON.parse(stored[0]?.choices ?? '{}').analytics === true &&
      JSON.parse(stored[1]?.choices ?? '{}').analytics === false &&
      stored.every((record) => record.config_version === 1 && record.mode === 'opt-in'),
    'the records carry the choices, the config version and the mode'
  )
  check(
    accepted.beaconStatus === 204 && rejected.beaconStatus === 204,
    `the endpoint answers 204 (got ${accepted.beaconStatus}, ${rejected.beaconStatus})`
  )
  check(
    !accepted.beaconSetsCookie && !rejected.beaconSetsCookie,
    'the beacon response sets no cookie'
  )
  check(
    accepted.appCookies.length === 0 && rejected.appCookies.length === 0,
    `the visitor holds no cookie of the app's host (${[...accepted.appCookies, ...rejected.appCookies].join(', ') || 'none'})`
  )
  // A cross-origin fetch only reads the body when the CORS header allowed it.
  check(
    accepted.region === 'null',
    `the region lookup answers a fetch from the shop's origin (region ${accepted.region} for loopback)`
  )

  // The admin finds the first visitor's choice and the project's numbers.
  await admin.goto(`${app}/consent`)
  await admin.getByRole('textbox', { name: 'Consent ID' }).fill(accepted.consentId.toUpperCase())
  await admin.getByRole('button', { name: 'Look up' }).click()
  const result = admin.getByRole('table', { name: 'Records of this consent ID' })
  await result.getByText('Fixture shop').waitFor()
  check(
    (await result.locator('tbody tr').count()) === 1 &&
      ((await result.textContent()) ?? '').includes('127.0.0.0'),
    'the lookup finds the record of the consent ID'
  )

  // Statistics are counted by the scheduler; here the script plays cron.
  await run(['php', 'artisan', 'consent:rollup', '--lag=0'])
  await admin.goto(`${projectUrl}/consent`)
  await admin.getByText('1 accepted · 1 rejected').first().waitFor()
  const figures = `${(await admin.locator('main').innerText()).replace(/\s+/g, ' ')} `
  check(
    /Choices 2 /.test(figures) && /Opt-in rate 50% /.test(figures),
    'the project shows 2 choices and half of them opted in for one accept and one reject'
  )

  // The latest records of the project, newest first, narrowed like an export.
  await admin.goto(`${app}/consent`)
  const latest = admin.getByRole('table', { name: 'Latest records' })
  await latest.locator('[data-record]').nth(1).waitFor()
  const listed = await latest.locator('[data-record]').allInnerTexts()
  check(
    listed.length === 2 &&
      (listed[0] ?? '').includes(rejected.consentId) &&
      (listed[1] ?? '').includes(accepted.consentId) &&
      listed.every((row) => row.includes('127.0.0.0') && row.includes('Chrome')),
    `the records list shows both records newest first with network and browser (${listed.length} rows)`
  )
  await admin.getByRole('combobox', { name: 'Choice' }).click()
  await admin.getByRole('option', { name: 'Rejected all' }).click()
  await admin.waitForURL(/outcome=rejected/)
  await latest.locator('[data-record]').filter({ hasNotText: accepted.consentId }).first().waitFor()
  const narrowed = await latest.locator('[data-record]').allInnerTexts()
  check(
    narrowed.length === 1 && (narrowed[0] ?? '').includes(rejected.consentId),
    `"Rejected all" leaves the one rejecting visitor (${narrowed.length} rows)`
  )
  const listCsv = (await Bun.file(await (await exported(admin, 'CSV', '#records')).path()).text())
    .replace('﻿', '')
    .trim()
    .split(/\r?\n/)
    .slice(1)
    .map(csvLine)
  check(
    listCsv.length === 1 && listCsv[0]?.[1] === rejected.consentId,
    `the list's Export carries its filters (${listCsv.length} rows)`
  )
  const clientPage = await client.newPage()
  await clientPage.goto(`${app}/consent`)
  const clientList = clientPage.getByRole('table', { name: 'Latest records' })
  await clientList.locator('[data-record]').nth(1).waitFor()
  check(
    (await clientList.locator('[data-record]').count()) === 2 &&
      (await clientPage
        .getByText('What visitors chose, as proof for you', { exact: true })
        .count()) === 1,
    "a client's person browses their own project's records, under a subtitle written for them"
  )
  await clientPage.close()

  // Acceptance 3: the client's exports open and match the stored records.
  await admin.goto(`${app}/consent`)
  await admin.getByRole('combobox', { name: 'Client' }).click()
  await admin.getByRole('option', { name: 'Demo client' }).click()
  const csv = await (await exported(admin, 'CSV')).path()
  const rows = (await Bun.file(csv).text())
    .replace('﻿', '')
    .trim()
    .split(/\r?\n/)
    .slice(1)
    .map(csvLine)
  check(
    rows.length === stored.length &&
      rows.every(
        (row, index) =>
          row[0] === stored[index]?.created_at &&
          row[1] === stored[index]?.consent_id &&
          row[10] === (stored[index]?.ac_string ?? '') &&
          row[11] === stored[index]?.ip &&
          row[12] === stored[index]?.browser &&
          row[13] === (stored[index]?.variant ?? '')
      ),
    `the CSV holds the ${stored.length} stored records, in order`
  )
  const pdf = await (await exported(admin, 'PDF')).path()
  const text = spawnSync('pdftotext', ['-raw', pdf, '-'], { encoding: 'utf8' })
  const flat = (text.stdout ?? '').replace(/\s+/g, '')
  check(
    text.status === 0 &&
      (await Bun.file(pdf).text()).startsWith('%PDF-') &&
      stored.every(
        (record) =>
          flat.includes(record.consent_id) && flat.includes(record.created_at.replace(/\s+/g, ''))
      ),
    'the PDF opens and lists every stored record'
  )

  // Always allow on a placeholder is a choice like the settings layer's: it becomes a record.
  const allowed = await allowFromPlaceholder(browser)
  const after = new Database(env.DB_DATABASE, { readonly: true })
  const newest = after
    .query<Pick<StoredRecord, 'consent_id' | 'choices' | 'services'>, []>(
      'select consent_id, choices, services from consent_records order by id desc limit 1'
    )
    .get()
  after.close()
  const allowedChoices = JSON.parse(newest?.choices ?? '{}')
  check(
    allowed.beaconStatus === 204 &&
      newest?.consent_id === allowed.consentId &&
      allowedChoices.marketing === false &&
      newest.services === '["youtube"]' &&
      allowedChoices.analytics === false &&
      allowed.loaded,
    `Always allow YouTube on a placeholder becomes a record of that service alone and loads the video (${newest?.choices}, ${newest?.services})`
  )

  if (shots) await screenshots(browser, projectUrl, accepted.consentId)
} finally {
  await browser?.close()
  site.stop(true)
  if (server.pid) process.kill(-server.pid)
  await rm(work, { recursive: true, force: true })
}

console.log(problems.length ? `\n✗ ${problems.length} problem(s)` : '\n✓ consent becomes a record')
process.exit(problems.length ? 1 : 0)

/** A fresh visitor on the shop who clicks one banner button. */
async function choose(browser: Browser, button: 'Accept all' | 'Reject all') {
  const visitor = await browser.newContext()
  const page = await visitor.newPage()
  const beacon = page.waitForResponse(
    (response) => response.url() === `${app}/api/consent` && response.request().method() === 'POST'
  )
  await page.goto(shop)
  await page
    .locator('[data-crumb-banner] .layer')
    .first()
    .getByRole('button', { name: button })
    .click()
  const response = await beacon
  const headers = await response.allHeaders()
  const cookies = await visitor.cookies()
  const state = cookies.find((cookie) => cookie.name === 'crumb')?.value ?? ''
  // The project has no region overrides, so ask the lookup from the shop's origin directly.
  const region = await page.evaluate(async (url) => {
    const answer = await fetch(url)
    return JSON.stringify((await answer.json()).region)
  }, `${app}/api/consent/region`)
  await visitor.close()

  return {
    consentId: decodeURIComponent(state).split('.')[0] ?? '',
    beaconStatus: response.status(),
    beaconSetsCookie: 'set-cookie' in headers,
    appCookies: cookies
      .filter((cookie) => cookie.domain === '127.0.0.1')
      .map((cookie) => cookie.name),
    region,
  }
}

/** A fresh visitor on the shop's unmarked embed who clicks Always allow on its placeholder. */
async function allowFromPlaceholder(browser: Browser) {
  const visitor = await browser.newContext()
  const page = await visitor.newPage()
  const beacon = page.waitForResponse(
    (response) => response.url() === `${app}/api/consent` && response.request().method() === 'POST'
  )
  await page.goto(`${shop}unmarked-iframe`)
  await page
    .frameLocator('iframe[data-crumb]')
    .getByRole('button', { name: 'Always allow YouTube' })
    .click()
  const response = await beacon
  const loaded = await page
    .waitForFunction(() => document.querySelector('iframe')?.src.includes('/embed/fixture'))
    .then(
      () => true,
      () => false
    )
  const state = (await visitor.cookies()).find((cookie) => cookie.name === 'crumb')?.value ?? ''
  await visitor.close()
  return {
    consentId: decodeURIComponent(state).split('.')[0] ?? '',
    beaconStatus: response.status(),
    loaded,
  }
}

/** One CSV line as fputcsv writes it: fields quoted when needed, quotes doubled. */
function csvLine(line: string): string[] {
  return [...line.matchAll(/(?:^|,)(?:"((?:[^"]|"")*)"|([^,]*))/g)].map((match) =>
    match[1] !== undefined ? match[1].replaceAll('""', '"') : (match[2] ?? '')
  )
}

/** Downloads from the labelled Export button in a section: the client export unless told otherwise. */
async function exported(page: Page, format: 'CSV' | 'PDF', section = '#export'): Promise<Download> {
  const download = page.waitForEvent('download')
  await page.locator(section).getByRole('button', { name: 'Export' }).click()
  await page.getByRole('menuitem', { name: format }).click()
  return download
}

async function signedIn(
  browser: Browser,
  role: string,
  colorScheme: 'light' | 'dark' = 'light',
  width = 1280
): Promise<BrowserContext> {
  const context = await browser.newContext({
    colorScheme,
    viewport: { width, height: 1000 },
    locale: 'en-GB',
    acceptDownloads: true,
  })
  const page = await context.newPage()
  await page.goto(`${app}/dev/login/${role}`)
  await page.waitForURL(`${app}/`)
  await page.close()
  return context
}

async function screenshots(browser: Browser, projectUrl: string, consentId: string): Promise<void> {
  const out = join(root, 'evidence/m05')
  await mkdir(out, { recursive: true })
  for (const scheme of ['light', 'dark'] as const) {
    for (const width of [360, 1280]) {
      for (const role of ['owner', 'client']) {
        const context = await signedIn(browser, role, scheme, width)
        const page = await context.newPage()
        await page.goto(`${app}/consent`)
        await page.getByRole('textbox', { name: 'Consent ID' }).fill(consentId)
        await page.getByRole('button', { name: 'Look up' }).click()
        await page
          .getByRole('table', { name: 'Records of this consent ID' })
          .getByText('Fixture shop')
          .waitFor()
        await page.waitForTimeout(300)
        await page.screenshot({
          path: join(out, `consent-${role}-${width}-${scheme}.png`),
          fullPage: true,
        })
        if (role === 'owner') {
          await page.goto(`${projectUrl}/consent`)
          await page.getByText('1 accepted · 1 rejected').first().waitFor()
          await page.waitForTimeout(400)
          await page.screenshot({
            path: join(out, `project-consent-${width}-${scheme}.png`),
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
        // The headers public/crumb/.htaccess sets on a shared host.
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
