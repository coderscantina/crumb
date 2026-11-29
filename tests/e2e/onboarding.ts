/**
 * End to end: a new team's first run, from an empty dashboard to its first
 * recorded choice, and a client's person's first visit.
 *
 *   bun run build && bun tests/e2e/onboarding.ts [--screenshots]
 *
 * Boots the app in shared-host mode on SQLite with the dev seed minus its
 * client (tests/e2e/onboarding-seed.php), so the team has nothing. In
 * Chromium the owner follows the guided start on the dashboard: adds a
 * client, creates a project, asks the client to approve the first publish;
 * the client's person signs in, reads the welcome, finds the publish that
 * waits for them and approves it; the owner copies the snippet and lets
 * crumb look for it; a beacon posted to the real consent route and one
 * `consent:rollup` later the guide is gone and the dashboard shows the
 * choice. With --screenshots every stage is shot at 360, 768 and 1280 px in
 * light and dark into evidence/ux/app/.
 */
import { spawn } from 'node:child_process'
import { randomBytes, randomUUID } from 'node:crypto'
import { mkdir, mkdtemp, rm } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join } from 'node:path'

import { type Browser, type BrowserContext, chromium, type Page } from 'playwright'

const root = new URL('../../', import.meta.url).pathname
const shots = process.argv.includes('--screenshots')
const out = join(root, 'evidence/ux/app')
const APP_PORT = await freePort()
const app = `http://127.0.0.1:${APP_PORT}`
const CLIENT = 'Bäckerei Sonnleitner'

const work = await mkdtemp(join(tmpdir(), 'crumb-onboarding-'))
const env: Record<string, string | undefined> = {
  ...process.env,
  APP_ENV: 'local',
  APP_DEBUG: 'true',
  APP_KEY: `base64:${randomBytes(32).toString('base64')}`,
  APP_URL: app,
  CRUMB_MODE: 'shared',
  DB_CONNECTION: 'sqlite',
  DB_DATABASE: join(work, 'db.sqlite'),
  MAIL_MAILER: 'array',
  CRUMB_PUBLISH_ROOT: join(work, 'published'),
  PHP_CLI_SERVER_WORKERS: '1',
}

const problems: string[] = []
const check = (ok: boolean, what: string) => {
  console.log(`${ok ? '✓' : '✗'} ${what}`)
  if (!ok) problems.push(what)
}

await mkdir(join(work, 'published'))
await Bun.write(join(work, 'db.sqlite'), '')
await run(['php', 'artisan', 'migrate:fresh', '--seed', '--force'])
await seed()

const server = spawn(
  'php',
  [
    '-S',
    `127.0.0.1:${APP_PORT}`,
    '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
  ],
  { cwd: join(root, 'public'), env, stdio: 'ignore', detached: true }
)
let browser: Browser | undefined

try {
  await waitFor(`${app}/up`)
  browser = await chromium.launch()
  if (shots) await mkdir(out, { recursive: true })

  const owner = await signedIn(browser, 'owner')
  const page = await owner.newPage()
  const guide = page.locator('[data-onboarding]')
  const step = (key: string) => guide.locator(`[data-step="${key}"]`)
  const current = () => guide.locator('[aria-current="step"]').getAttribute('data-step')

  // An empty team: the guide, and no page of zeros.
  await page.goto(app)
  await guide.waitFor()
  check(
    (await current()) === 'client' &&
      (await guide.getByText('0 of 5 done').count()) === 1 &&
      (await page.getByText('Choices over time').count()) === 0,
    'an empty team gets the guided start instead of empty statistics'
  )
  await capture(browser, 'onboarding-empty', '/')

  // Step 1: the client.
  await step('client').getByRole('button', { name: 'Add client' }).click()
  const addClient = page.getByRole('dialog')
  await addClient.getByLabel('Name').fill(CLIENT)
  await addClient.getByText('Approve before publish').click()
  await addClient.getByRole('button', { name: 'Add client' }).click()
  await addClient.waitFor({ state: 'detached' })
  await step('client').and(page.locator('[data-state="done"]')).waitFor()
  check((await current()) === 'project', 'adding a client ticks the first step off')

  // Step 2: the project. The dialog opens on the new project.
  await step('project').getByRole('button', { name: 'New project' }).click()
  const addProject = page.getByRole('dialog')
  await addProject.getByLabel('Name').fill('Onlineshop')
  await addProject.getByLabel('Domains').fill('shop.sonnleitner.example')
  await addProject.getByRole('button', { name: 'New project' }).click()
  await page.waitForURL(/\/projects\/[0-9a-z]{26}$/i)
  const projectUrl = page.url()

  // Step 3: publish. The guide leads to the project; this client approves first.
  await page.goto(app)
  await step('publish').and(page.locator('[aria-current="step"]')).waitFor()
  await capture(browser, 'onboarding-publish', '/')
  await step('publish').getByRole('link', { name: 'Open the project' }).click()
  await page.waitForURL(projectUrl)
  // A banner links the site's privacy policy; without one nothing publishes.
  await page.goto(`${projectUrl}/settings`)
  await page.getByLabel('Privacy policy').fill('https://shop.sonnleitner.example/datenschutz')
  await page.getByRole('button', { name: 'Save', exact: true }).click()
  await page.getByText('Settings saved').waitFor()
  await page.goto(projectUrl)
  await page.getByRole('button', { name: 'Review and publish' }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'Ask the client to approve' }).click()
  await page
    .locator('[data-publish-result]')
    .getByText('It goes live once one of their people approves it')
    .waitFor()
  check(true, 'the publish step opens the project, where the first version is sent for approval')

  // The client's person: a welcome, and the publish that waits for them.
  await seed(CLIENT)
  const client = await signedIn(browser, 'client')
  const theirs = await client.newPage()
  await theirs.goto(app)
  const welcome = theirs.locator('[data-client-welcome]')
  await welcome.getByRole('heading', { name: 'Welcome, Client' }).waitFor()
  await welcome.getByRole('link', { name: 'Review' }).waitFor()
  check(
    (await welcome.getByText(`Dev team runs the cookie banners of ${CLIENT} here.`).count()) ===
      1 &&
      (await welcome.getByText('1 publish waits for your approval').count()) === 1 &&
      (await theirs.locator('[data-onboarding]').count()) === 0,
    "a client's person is welcomed to their client and sees what waits for them"
  )
  await capture(browser, 'client-welcome', '/', 'client')
  await welcome.getByRole('link', { name: 'Review' }).click()
  await theirs.waitForURL(projectUrl)
  await theirs.getByRole('button', { name: 'Approve and publish' }).click()
  await theirs.getByText('Version 1').first().waitFor()
  // The notification is queued once the approval's response has gone out: drain the queue until it arrives.
  const inbox = page.getByText('Version 1 of Onlineshop is live')
  let heard = false
  for (let attempt = 0; attempt < 5 && !heard; attempt++) {
    await run(['php', 'artisan', 'queue:work', '--queue=reactive,default', '--stop-when-empty'])
    await page.goto(`${app}/notifications`)
    heard = await inbox
      .waitFor({ timeout: 2_000 })
      .then(() => true)
      .catch(() => false)
  }
  check(heard, 'the owner hears in their inbox that the client approved the first version')
  await theirs.goto(app)
  await welcome.getByRole('button', { name: 'Got it' }).click()
  await welcome.waitFor({ state: 'detached' })
  await theirs.reload()
  await theirs.getByRole('heading', { level: 1, name: 'Dashboard' }).waitFor()
  await theirs.waitForLoadState('networkidle')
  check(
    (await welcome.count()) === 0,
    'approving clears the wait, and the welcome stays away once it was put aside'
  )
  await client.close()

  // Step 4: the snippet, with the project's own file, and the check of the site.
  await page.goto(app)
  await step('snippet').and(page.locator('[aria-current="step"]')).waitFor()
  const snippet = (await step('snippet').locator('[data-snippet]').textContent()) ?? ''
  const key = /\/p_([a-z0-9]{12})\.js/.exec(snippet)?.[1] ?? ''
  check(
    snippet === `<script src="${app}/crumb/p_${key}.js"></script>` && key !== '',
    'the snippet step shows the tag with the published file of this project'
  )
  await step('snippet').getByRole('button', { name: 'Check the site' }).click()
  await step('snippet').getByText('Not found yet on shop.sonnleitner.example.').waitFor()
  check(true, 'checking a site without the tag says where it is missing')
  await capture(browser, 'onboarding-snippet', '/')

  // The same step on a phone: the tag scrolls inside its own box.
  const phone = await signedIn(browser, 'owner', 'light', 360)
  const small = await phone.newPage()
  await small.goto(app)
  await small.locator('[data-onboarding] [data-snippet]').waitFor()
  const overflow = await small.evaluate(
    () => document.documentElement.scrollWidth - document.documentElement.clientWidth
  )
  check(overflow <= 0, `at 360 px the guide has no sideways scroll (${overflow}px)`)
  await phone.close()

  // Step 5: a visitor's choice reaches the consent route; the rollup counts it.
  const beacon = await globalThis.fetch(`${app}/api/consent`, {
    method: 'POST',
    headers: { 'Content-Type': 'text/plain' },
    body: JSON.stringify({
      project: key,
      version: 1,
      consentId: randomUUID(),
      choices: { functional: true, analytics: true, marketing: false },
      mode: 'opt-in',
      region: null,
      gpc: false,
      tcString: null,
    }),
  })
  // The rollup counts what arrived before it started.
  await Bun.sleep(1100)
  await run(['php', 'artisan', 'consent:rollup', '--lag=0'])
  await page.reload()
  await page.getByText('Choices over time').waitFor()
  check(
    beacon.status === 204 && (await guide.count()) === 0,
    `the first recorded choice ends the guide (beacon ${beacon.status})`
  )
  const row = page.getByRole('row').filter({ hasText: 'Onlineshop' })
  await row.waitFor()
  // A cell repeats its column's name for the stacked phone layout.
  const cells = (await row.getByRole('cell').allTextContents()).map((cell) => cell.trim())
  check(
    cells[0] === 'Onlineshop' &&
      cells.includes('Choices1 Choices') &&
      cells.includes('Opt-in100% Opt-in'),
    `the dashboard then shows the project with its one choice, opted in (${cells.join(' | ')})`
  )
  await capture(browser, 'dashboard-first-choice', '/')

  // Putting the guide away is remembered.
  const member = await signedIn(browser, 'member')
  const other = await member.newPage()
  await other.goto(app)
  await other.getByText('Choices over time').waitFor()
  check(
    (await other.locator('[data-onboarding]').count()) === 0,
    'a colleague sees no guide either'
  )
  await member.close()

  await owner.close()
} finally {
  await browser?.close()
  if (server.pid) process.kill(-server.pid)
  await rm(work, { recursive: true, force: true })
}

console.log(
  problems.length ? `\n✗ ${problems.length} problem(s)` : '\n✓ a new team reaches its first choice'
)
process.exit(problems.length ? 1 : 0)

async function signedIn(
  browser: Browser,
  role: string,
  colorScheme: 'light' | 'dark' = 'light',
  width = 1280
): Promise<BrowserContext> {
  const context = await browser.newContext({
    colorScheme,
    viewport: { width, height: width < 500 ? 780 : 900 },
    locale: 'en-GB',
  })
  const page = await context.newPage()
  await page.goto(`${app}/dev/login/${role}`)
  await page.waitForURL(`${app}/`)
  await page.close()
  return context
}

/** With --screenshots: the page as `role` sees it now, at three widths in both modes. */
async function capture(browser: Browser, name: string, path: string, role = 'owner') {
  if (!shots) return
  for (const scheme of ['light', 'dark'] as const) {
    for (const width of [360, 768, 1280]) {
      const context = await signedIn(browser, role, scheme, width)
      const page: Page = await context.newPage()
      await page.goto(`${app}${path}`)
      await page.waitForLoadState('networkidle')
      await page.waitForTimeout(400)
      await page.screenshot({ path: join(out, `${name}-${width}-${scheme}.png`) })
      await context.close()
    }
  }
}

async function seed(client = ''): Promise<void> {
  env.ONBOARDING_CLIENT = client
  await run([
    'php',
    'artisan',
    'tinker',
    `--execute=require '${root}tests/e2e/onboarding-seed.php';`,
  ])
}

async function run(command: string[]): Promise<void> {
  const child = spawn(command[0] ?? '', command.slice(1), { cwd: root, env, stdio: 'inherit' })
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

async function freePort(): Promise<number> {
  const probe = Bun.listen({ hostname: '127.0.0.1', port: 0, socket: { data() {} } })
  const port = probe.port
  probe.stop(true)
  return port
}
