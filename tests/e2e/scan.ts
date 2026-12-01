/**
 * End to end: both scanner drivers scan the fixture sites through the app.
 *
 *   bun run build && bun tests/e2e/scan.ts [--screenshots]
 *
 * Boots the app in shared-host mode on SQLite with the dev seed and gives
 * the seeded team one project per fixture deployment (packages/fixtures),
 * with the fixture config's key and services. The fixture server publishes
 * the real runtime build, the way the runtime's browser tests do.
 *
 * Round 1 runs the worker CLI (packages/scanner) against the app with an
 * installation token. Round 2 switches the install to the Cloudflare driver
 * and drains the queue, so RunCloudflareScan calls a stand-in for
 * Cloudflare's /script endpoint that loads the pages in a local Chromium
 * (packages/scanner/test/fake-cloudflare.ts). Every stored result must equal
 * the expected one (compareScans), no consent beacon may reach the fixture
 * install, the blog's late chat widget must be a violation that alerted the
 * team, and a tampered result must be refused. A finished scan's report
 * opens from its signed link without signing in, refuses a changed link,
 * and reaches a subscriber in the weekly email.
 *
 * With --screenshots, the findings UI is shot at 360 and 1280 px in light
 * and dark into evidence/m06/, for the agency and for the client, with an
 * AI suggestion and explanation from a stand-in model (not OpenRouter).
 */
import { type ChildProcess, spawn } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { mkdir, mkdtemp, rm } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join } from 'node:path'

import { type Browser, type BrowserContext, chromium } from 'playwright'

import {
  compareScans,
  deployments,
  readFixture,
  schemaErrors,
} from '../../packages/fixtures/src/index.ts'
import type { ScanResult } from '../../packages/runtime/src/contract.ts'
import { serve } from '../../packages/runtime/test/browser/harness.ts'
import { runJob, sign } from '../../packages/scanner/src/worker.ts'
import { startFakeCloudflare } from '../../packages/scanner/test/fake-cloudflare.ts'

const root = new URL('../../', import.meta.url).pathname
const shots = process.argv.includes('--screenshots')
const APP_PORT = 8794
const app = `http://127.0.0.1:${APP_PORT}`

const work = await mkdtemp(join(tmpdir(), 'crumb-e2e-scan-'))
const problems: string[] = []
const check = (ok: boolean, what: string) => {
  console.log(`${ok ? '✓' : '✗'} ${what}`)
  if (!ok) problems.push(what)
}

const site = await serve()
const browser: Browser = await chromium.launch()
const cloudflare = startFakeCloudflare({ browser, accountId: 'e2e', token: 'cf-e2e' })
const model = fakeModel()

const crumbHost = site.url('http://crumb.localhost/').replace(/\/$/, '')
const env: Record<string, string> = {
  ...(process.env as Record<string, string>),
  APP_ENV: 'local',
  APP_DEBUG: 'true',
  APP_KEY: `base64:${randomBytes(32).toString('base64')}`,
  APP_URL: app,
  CRUMB_MODE: 'shared',
  DB_CONNECTION: 'sqlite',
  DB_DATABASE: join(work, 'db.sqlite'),
  QUEUE_CONNECTION: 'database',
  MAIL_MAILER: 'array',
  CRUMB_PUBLISH_ROOT: join(work, 'published'),
  CRUMB_PUBLISH_URL: crumbHost,
  CRUMB_CONSENT_ENDPOINT: `${crumbHost}/api/consent`,
  CLOUDFLARE_ACCOUNT_ID: 'e2e',
  CLOUDFLARE_BROWSER_TOKEN: 'cf-e2e',
  CLOUDFLARE_API_URL: cloudflare.baseUrl,
  OPENROUTER_API_KEY: 'stand-in',
  OPENROUTER_BASE_URL: `http://127.0.0.1:${model.port}/api/v1`,
  PHP_CLI_SERVER_WORKERS: '1',
}
const helper = join(root, 'tests/e2e/scan-helper.php')

let server: ChildProcess | undefined

try {
  await Bun.write(env.DB_DATABASE ?? '', '')
  await run(['php', 'artisan', 'migrate:fresh', '--seed', '--force'])
  const setup = JSON.parse(await php('setup', JSON.stringify(await deploymentsWithPages()))) as {
    projects: Record<string, string>
    token: string
    secret: string
  }
  server = spawn(
    'php',
    [
      '-S',
      `127.0.0.1:${APP_PORT}`,
      '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
    ],
    { cwd: join(root, 'public'), env, stdio: 'ignore', detached: true }
  )
  await waitFor(`${app}/up`)
  const installation = { url: app, token: setup.token, secret: setup.secret }

  // Round 1: the worker CLI pulls the three jobs and posts signed results.
  await php('queue')
  await run(['bun', 'packages/scanner/src/cli.ts', '--once'], {
    CRUMB_URL: app,
    CRUMB_SCANNER_TOKEN: setup.token,
    CRUMB_SCANNER_SECRET: setup.secret,
  })
  // The violation alert is a queued notification; cron drains the queue.
  await run(['php', 'artisan', 'queue:work', '--stop-when-empty', '--tries=1'])
  await compareRound('playwright-worker')

  // Round 2: the Cloudflare driver, as a queued job drained like cron does.
  await php('queue', '', { CRUMB_SCANNER_DRIVER: 'cloudflare' })
  await run(['php', 'artisan', 'queue:work', '--stop-when-empty', '--tries=1'], {
    CRUMB_SCANNER_DRIVER: 'cloudflare',
  })
  await compareRound('cloudflare')
  check(
    cloudflare.sessions.opened > 0 && cloudflare.sessions.open === 0,
    `the Cloudflare driver opened ${cloudflare.sessions.opened} browser sessions and closed every one`
  )

  check(
    site.beacons.length === 0,
    `no consent beacon reached the fixture install (${site.beacons.length})`
  )

  // A tampered result is refused; the genuine one is then taken.
  await php('queue', 'shop.localhost')
  const job = await fetch(`${app}/api/scanner/jobs`, {
    headers: { authorization: `Bearer ${setup.token}` },
  }).then((r) => r.json())
  const body = JSON.stringify(await runJob(browser, job))
  const signature = sign(body, setup.secret)
  const tampered = body.replaceAll('"name":"_ga"', '"name":"harmless"')
  const post = (payload: string) =>
    fetch(`${app}/api/scanner/results`, {
      method: 'POST',
      headers: {
        authorization: `Bearer ${setup.token}`,
        'content-type': 'application/json',
        accept: 'application/json',
        'x-crumb-signature': signature,
      },
      body: payload,
    }).then((response) => response.status)
  check(
    tampered !== body && (await post(tampered)) === 401,
    'a tampered result is refused with 401'
  )
  check((await post(body)) === 204, 'the same result untampered is taken')
  check((await post(body)) === 409, 'and a replay of it is refused with 409')

  if (shots) await screenshots(setup.projects['blog.localhost'] ?? '', installation.url)

  // A finding becomes a service in a click: the dialog comes prefilled, and
  // the finding names the new service as soon as it exists.
  const agency = await signedIn('owner', 'light', 1280)
  const admin = await agency.newPage()
  await admin.goto(`${app}/projects/${setup.projects['blog.localhost']}/scans`)
  await admin.getByRole('button', { name: 'Add as service' }).first().click()
  const dialog = admin.getByRole('dialog')
  const prefilled = (await dialog.getByLabel('Key').inputValue()).startsWith('s-')
  const values = await dialog
    .locator('input')
    .evaluateAll((inputs) => inputs.map((input) => (input as HTMLInputElement).value))
  // The cookie row, and the name too when no source names a vendor.
  const cookie = values.filter((value) => value === 'chat_uid').length
  // Without an AI suggestion nothing says who runs it, so a person fills that in.
  if ((await dialog.getByLabel('Vendor').inputValue()) === '') {
    await dialog.getByLabel('Vendor').fill('Fixture Chat')
    await dialog.getByLabel('Description').fill('The chat widget.')
  }
  await dialog.getByLabel('Privacy policy').fill('https://chat.example/privacy')
  await dialog.getByRole('button', { name: 'Add service' }).click()
  await dialog.waitFor({ state: 'detached' })
  await admin
    .getByText('runs before consent')
    .first()
    .waitFor({ timeout: 10_000 })
    .catch(() => null)
  check(
    prefilled && cookie >= 1 && (await admin.getByText('runs before consent').count()) === 1,
    'Add as service opens a prefilled dialog, and the finding then names its new service'
  )
  check(
    (await admin.locator('#app-page-actions [data-scan-now]').count()) === 1,
    'Scan now sits in the title row'
  )

  // A finished scan's report goes to a client as a signed link that needs no login.
  await admin.locator('[data-share-report]').click()
  const link = await admin.locator('[data-report-link] input').inputValue()
  await admin.keyboard.press('Escape')
  const visitor = await browser.newContext({ locale: 'en-GB' })
  const reader = await visitor.newPage()
  await reader.goto(link)
  await reader.locator('[data-scan-report]').waitFor()
  const report = (await reader.locator('main').innerText()).replace(/\s+/g, ' ')
  check(
    link.startsWith(`${app}/reports/scans/`) &&
      report.includes('Scan report') &&
      report.includes('things set before consent') &&
      report.includes('chat_uid') &&
      /Pages in this scan \(\d+\)/.test(report) &&
      /Before consent: \d+ of \d+ pages observed/.test(report) &&
      /After accepting all: \d+ of \d+ pages observed/.test(report) &&
      report.includes('Since the scan before'),
    'the shared link opens the report without signing in: findings, coverage per pass, pages, changes'
  )
  await reader.goto(
    link.replace(/signature=([0-9a-f])/, (_, first) => `signature=${first === '0' ? '1' : '0'}`)
  )
  check(
    await reader
      .getByText('This link no longer opens the report')
      .waitFor({ timeout: 10_000 })
      .then(() => true)
      .catch(() => false),
    'a changed link opens no report'
  )
  await visitor.close()

  // The weekly email, opted into on the project, links to the latest report.
  await admin.getByRole('combobox', { name: 'Weekly report by email' }).click()
  await admin.getByRole('option', { name: 'For this project' }).click()
  await admin.getByText('Weekly report updated.').waitFor()
  await run(['php', 'artisan', 'scans:reports'])
  const mail = await capture(['php', 'artisan', 'queue:work', '--stop-when-empty', '--tries=1'], {
    MAIL_MAILER: 'log',
    LOG_CHANNEL: 'stderr',
  })
  const mailed = mail.match(
    /http:\/\/127\.0\.0\.1:\d+\/reports\/scans\/[0-9a-z]+\?expires=\d+&(?:amp;)?signature=[0-9a-f]+/
  )?.[0]
  const reader2 = await browser.newContext({ locale: 'en-GB' })
  const opened = await reader2.newPage()
  if (mailed) await opened.goto(mailed.replace('&amp;', '&'))
  const shown =
    mailed !== undefined &&
    (await opened
      .locator('[data-scan-report]')
      .waitFor({ timeout: 10_000 })
      .then(() => true)
      .catch(() => false))
  check(
    mail.includes('Your weekly scan report') && mailed !== undefined && shown,
    'the weekly email reaches the subscriber with a working report link'
  )
  await reader2.close()
  await agency.close()
} finally {
  if (server?.pid) process.kill(-server.pid)
  await cloudflare.stop()
  model.server.stop(true)
  await browser.close()
  await site.stop()
  await rm(work, { recursive: true, force: true })
}

console.log(
  problems.length
    ? `\n✗ ${problems.length} problem(s)`
    : '\n✓ both drivers scan the fixture sites as expected'
)
process.exit(problems.length ? 1 : 0)

/** Every deployment with its fixture config and the pages of its scan job, served by the fixture server. */
async function deploymentsWithPages() {
  return Promise.all(
    deployments.map(async ({ host, config }) => ({
      host,
      config: await readFixture('Config', `configs/${config}.json`),
      pages: (await readFixture('ScanJob', `scan-jobs/${host}.json`)).pages.map((page) =>
        site.url(page)
      ),
    }))
  )
}

async function compareRound(driver: string): Promise<void> {
  const stored = JSON.parse(await php('results', driver)) as Record<
    string,
    { result: ScanResult | null; violations: string[]; alerted: boolean }
  >
  for (const { host } of deployments) {
    const expected = await readFixture('ScanResult', `expected/${host}.json`)
    const actual = stored[host]?.result
    if (!actual) {
      check(false, `${driver}: ${host} has a stored result`)
      continue
    }
    const differences = [
      ...schemaErrors('ScanResult', actual).map((e) => `schema ${e}`),
      ...compareScans(actual, expected),
    ]
    check(
      differences.length === 0,
      `${driver}: ${host} equals the expected result (${actual.pages.length} page loads)`
    )
    for (const difference of differences) console.log(`     ${difference}`)
  }
  const blog = stored['blog.localhost']
  const chat = ['chat:open', 'chat:visitor', 'chat_uid', 'widget.localhost']
  check(
    JSON.stringify(blog?.violations.slice().sort()) === JSON.stringify(chat),
    `${driver}: the late chat widget on the blog is flagged before consent (${blog?.violations.join(', ')})`
  )
  check(blog?.alerted === true, `${driver}: the violation alerted the team`)
  for (const host of ['shop.localhost', 'blog-tcf.localhost']) {
    const violations = stored[host]?.violations ?? []
    check(
      host === 'blog-tcf.localhost' ? violations.length === 4 : violations.length === 0,
      `${driver}: ${host} has ${violations.length} violations`
    )
  }
}

async function screenshots(projectId: string, base: string): Promise<void> {
  const out = join(root, 'evidence/m06')
  await mkdir(out, { recursive: true })
  const url = `${base}/projects/${projectId}/scans`

  // The agency asks for AI suggestions once; they stay on the findings.
  const agency = await signedIn('owner', 'light', 1280)
  const page = await agency.newPage()
  await page.goto(url)
  await page.getByRole('button', { name: 'Suggest with AI' }).click()
  await page.getByText('AI suggestion').first().waitFor()
  await agency.close()

  for (const role of ['owner', 'client'] as const) {
    for (const scheme of ['light', 'dark'] as const) {
      for (const width of [360, 1280]) {
        const context = await signedIn(role, scheme, width)
        const tab = await context.newPage()
        await tab.goto(url)
        await tab.getByText('things set before consent').waitFor()
        await tab.getByRole('button', { name: 'Explain' }).click()
        await tab.getByText('Written by AI').waitFor()
        await tab.waitForTimeout(300)
        await tab.screenshot({
          path: join(
            out,
            `findings-${role === 'owner' ? 'agency' : 'client'}-${width}-${scheme}.png`
          ),
          fullPage: true,
        })
        await context.close()
      }
    }
  }
  console.log(`✓ screenshots in ${out}`)
}

async function signedIn(
  role: string,
  colorScheme: 'light' | 'dark',
  width: number
): Promise<BrowserContext> {
  // Tall enough that nothing scrolls: a full-page shot of a scrolling
  // layout repeats its fixed header and tab bar mid-page.
  const context = await browser.newContext({
    colorScheme,
    viewport: { width, height: width < 768 ? 2400 : 1300 },
    locale: 'en-GB',
  })
  const page = await context.newPage()
  await page.goto(`${app}/dev/login/${role}`)
  await page.waitForURL(`${app}/`)
  await page.close()
  return context
}

/**
 * Plays OpenRouter's streamed chat completions for the screenshots: a fixed
 * classification for the blog's chat widget and a fixed explanation.
 */
function fakeModel() {
  const frame = (content: string) =>
    `data: ${JSON.stringify({ choices: [{ delta: { content } }] })}\n\n`
  const server = Bun.serve({
    hostname: '127.0.0.1',
    port: 0,
    async fetch(request) {
      if (request.method !== 'POST') return Response.json({ data: [] })
      const body = (await request.json()) as { messages: { role: string; content: string }[] }
      const [system = '', user = ''] = body.messages.map((message) => message.content)
      let answer =
        'The scan found a chat widget that starts before your visitors choose. It stores a visitor ID in a cookie and in the browser, and loads from widget.localhost. Your agency should add it to the banner, so it waits for consent.\n\nAfter Accept all, Google Analytics and YouTube run as listed in your banner.'
      if (system.startsWith('You classify')) {
        const ids = [
          ...user.matchAll(/"id": "([0-9a-z]+)",\s*"type": "(\w+)",\s*"name": "([^"]+)"/g),
        ]
        answer = JSON.stringify({
          findings: ids.map(([, id, , name]) => ({
            id,
            category:
              name?.startsWith('chat') || name === 'widget.localhost' ? 'functional' : 'marketing',
            vendor:
              name?.startsWith('chat') || name === 'widget.localhost' ? 'Fixture Chat' : 'Unknown',
            description:
              name?.startsWith('chat') || name === 'widget.localhost'
                ? 'Remembers the visitor of the chat widget.'
                : 'Not enough to tell.',
          })),
        })
      }
      return new Response(`${frame(answer)}data: [DONE]\n\n`, {
        headers: { 'content-type': 'text/event-stream' },
      })
    },
  })
  return { server, port: server.port }
}

function php(command: string, input = '', extra: Record<string, string> = {}): Promise<string> {
  return new Promise((resolve, reject) => {
    const child = spawn('php', [helper, root, command, input], {
      cwd: root,
      env: { ...env, ...extra },
    })
    let out = ''
    let err = ''
    child.stdout.on('data', (chunk) => (out += chunk))
    child.stderr.on('data', (chunk) => (err += chunk))
    child.on('exit', (code) =>
      code === 0
        ? resolve(out)
        : reject(new Error(`helper ${command} exited with ${code}: ${err}${out}`))
    )
  })
}

async function run(command: string[], extra: Record<string, string> = {}): Promise<void> {
  const child = spawn(command[0] ?? '', command.slice(1), {
    cwd: root,
    env: { ...env, ...extra },
    stdio: 'inherit',
  })
  const code = await new Promise<number | null>((resolve) => child.on('exit', resolve))
  if (code !== 0) throw new Error(`${command.join(' ')} exited with ${code}`)
}

/** Runs a command and returns what it wrote to stdout and stderr. */
async function capture(command: string[], extra: Record<string, string> = {}): Promise<string> {
  const child = spawn(command[0] ?? '', command.slice(1), { cwd: root, env: { ...env, ...extra } })
  let out = ''
  child.stdout.on('data', (chunk) => (out += chunk))
  child.stderr.on('data', (chunk) => (out += chunk))
  const code = await new Promise<number | null>((resolve) => child.on('exit', resolve))
  if (code !== 0) throw new Error(`${command.join(' ')} exited with ${code}: ${out}`)
  return out
}

async function waitFor(url: string): Promise<void> {
  for (let i = 0; i < 100; i++) {
    if (
      await globalThis
        .fetch(url)
        .then((r) => r.ok)
        .catch(() => false)
    )
      return
    await Bun.sleep(100)
  }
  throw new Error(`${url} did not answer`)
}
