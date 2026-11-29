/**
 * End to end: hosted crumb's way in, from the waitlist to an open app.
 *
 *   bun run build && bun tests/e2e/hosted.ts [--screenshots]
 *
 * Boots the app with CRUMB_HOSTED=true in shared-host mode on SQLite with
 * roles only (no dev seed, so no team exists). In Chromium a visitor finds
 * the waitlist from the sign-in page and joins it; `php artisan hosted:invite`
 * mails the signup link (the log mailer writes it to the command's output);
 * the link creates the agency's team, the app sends its owner to the DPA
 * step, and only after accepting does the dashboard open. With --screenshots
 * the waitlist, signup and DPA pages are shot at 360 and 1280 px in light and
 * dark into evidence/m09/.
 */
import { spawn } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { mkdir, mkdtemp, rm } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join } from 'node:path'

import { type Browser, chromium, type Page } from 'playwright'

const root = new URL('../../', import.meta.url).pathname
const shots = process.argv.includes('--screenshots')
const out = join(root, 'evidence/m09')
const APP_PORT = 8795
const app = `http://127.0.0.1:${APP_PORT}`
const email = 'ada@lovelace.test'
const password = 'a-long-passphrase'

const work = await mkdtemp(join(tmpdir(), 'crumb-hosted-'))
const env = {
  ...process.env,
  APP_ENV: 'local',
  APP_DEBUG: 'true',
  APP_KEY: `base64:${randomBytes(32).toString('base64')}`,
  APP_URL: app,
  CRUMB_MODE: 'shared',
  CRUMB_HOSTED: 'true',
  DB_CONNECTION: 'sqlite',
  DB_DATABASE: join(work, 'db.sqlite'),
  // The invite mail goes to the log, and the log to the command's output.
  MAIL_MAILER: 'log',
  LOG_CHANNEL: 'stderr',
  PHP_CLI_SERVER_WORKERS: '1',
}

const problems: string[] = []
const check = (ok: boolean, what: string) => {
  console.log(`${ok ? '✓' : '✗'} ${what}`)
  if (!ok) problems.push(what)
}

await Bun.write(env.DB_DATABASE, '')
await run(['php', 'artisan', 'migrate:fresh', '--force'])
await run(['php', 'artisan', 'kit:setup', '--force'])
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

  // The waitlist, found from the sign-in page.
  const visitor = await (
    await browser.newContext({ viewport: { width: 1280, height: 900 } })
  ).newPage()
  await visitor.goto(`${app}/login`)
  await visitor.getByRole('link', { name: 'Join the waitlist' }).click()
  await visitor.waitForURL(`${app}/waitlist`)
  check(
    (await visitor.getByRole('link', { name: 'Create one' }).count()) === 0,
    'the sign-in page offers the waitlist, not open registration'
  )
  if (shots) await shoot(browser, 'waitlist', '/waitlist')
  await visitor.getByLabel('Email').fill(email)
  await visitor.getByLabel('Name').fill('Ada Lovelace')
  await visitor.getByLabel('Agency').fill('Lovelace Digital')
  await visitor
    .getByLabel(/What will you use crumb for/)
    .fill('About 40 client sites, mostly shops.')
  await visitor.getByRole('button', { name: 'Join the waitlist' }).click()
  await visitor.getByText(`We wrote down ${email}`).waitFor()
  check(true, 'a visitor joins the waitlist')

  const waitlist = await output(['php', 'artisan', 'hosted:waitlist'])
  check(waitlist.includes(email) && waitlist.includes('waiting'), 'hosted:waitlist lists the entry')

  // The operator's approval mails the link.
  const mail = (await output(['php', 'artisan', 'hosted:invite', email]))
    .replace(/=\r?\n/g, '')
    .replaceAll('=3D', '=')
  const link =
    mail.match(/http:\/\/127\.0\.0\.1:\d+\/signup\/[0-9a-z]{26}\?token=[A-Za-z0-9]{48}/i)?.[0] ?? ''
  check(link !== '', 'hosted:invite mails a signup link')
  if (shots) await shoot(browser, 'signup', link.slice(app.length))

  // The link creates the team; the app opens on the DPA step.
  const owner = await (
    await browser.newContext({ viewport: { width: 1280, height: 900 } })
  ).newPage()
  await owner.goto(link)
  await owner.getByLabel('Agency').waitFor()
  check(
    (await owner.getByLabel('Agency').inputValue()) === 'Lovelace Digital',
    'the signup suggests the agency from the waitlist'
  )
  await owner.locator('#password').fill(password)
  await owner.locator('#password_confirmation').fill(password)
  await owner.getByRole('button', { name: 'Create team' }).click()
  await owner.waitForURL(`${app}/dpa`)
  await owner.getByText("UNREVIEWED DRAFT BY CLAUDE FOR MIKE'S EDIT, NOT YET IN FORCE.").waitFor()
  check(true, 'a completed signup lands on the DPA step with the draft marked as not in force')

  await owner.goto(`${app}/projects`)
  await owner.waitForURL(`${app}/dpa`)
  check(true, 'the projects page sends a team without the DPA back to the DPA step')
  if (shots) await shoot(browser, 'dpa', '/dpa', true)

  const accept = owner.getByRole('button', { name: 'Accept and continue' })
  check(await accept.isDisabled(), 'accepting needs the checkbox')
  await owner.getByLabel(/accept it on behalf of Lovelace Digital/).check()
  await accept.click()
  await owner.waitForURL(`${app}/`)
  await owner.goto(`${app}/projects`)
  await owner.getByRole('button', { name: 'New project' }).waitFor()
  check(
    owner.url() === `${app}/projects`,
    'after accepting, the team works: the projects page opens'
  )

  const signups = await output(['php', 'artisan', 'hosted:waitlist', '--all'])
  check(signups.includes('team created'), 'the signup is recorded as completed')
} finally {
  await browser?.close()
  if (server.pid) process.kill(-server.pid)
  await rm(work, { recursive: true, force: true })
}

if (problems.length > 0) {
  console.error(`\n${problems.length} check(s) failed`)
  process.exit(1)
}
console.log(shots ? `\nhosted signup works; screenshots in ${out}` : '\nhosted signup works')

/** One page at 360 and 1280 px in light and dark. The DPA page signs in first, so the guard sends it there. */
async function shoot(browser: Browser, name: string, path: string, signIn = false): Promise<void> {
  for (const colorScheme of ['light', 'dark'] as const) {
    for (const width of [360, 1280]) {
      const context = await browser.newContext({
        colorScheme,
        viewport: { width, height: 900 },
        locale: 'en-GB',
      })
      const page = await context.newPage()
      if (signIn) await logIn(page)
      await page.goto(`${app}${path}`)
      await page.waitForLoadState('networkidle')
      await page.screenshot({
        path: join(out, `${name}-${width}-${colorScheme}.png`),
        fullPage: true,
      })
      await context.close()
    }
  }
}

async function logIn(page: Page): Promise<void> {
  await page.goto(`${app}/login`)
  await page.getByLabel('Email').fill(email)
  await page.locator('#password').fill(password)
  await page.getByRole('button', { name: 'Sign in', exact: true }).click()
  await page.waitForURL(`${app}/dpa`)
}

async function run(command: string[]): Promise<void> {
  const child = spawn(command[0] ?? '', command.slice(1), { cwd: root, env, stdio: 'inherit' })
  const code = await new Promise<number | null>((resolve) => child.on('exit', resolve))
  if (code !== 0) throw new Error(`${command.join(' ')} exited with ${code}`)
}

async function output(command: string[]): Promise<string> {
  const child = Bun.spawn(command, { cwd: root, env, stdout: 'pipe', stderr: 'pipe' })
  const [stdout, stderr, code] = await Promise.all([
    new Response(child.stdout).text(),
    new Response(child.stderr).text(),
    child.exited,
  ])
  if (code !== 0) throw new Error(`${command.join(' ')} exited with ${code}: ${stderr}`)
  return stdout + stderr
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
