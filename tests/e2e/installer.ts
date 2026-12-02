/**
 * The shared-host zip end to end, the way a host without a shell meets it
 * (decision 0014):
 *
 *   bun run build && bun tests/e2e/installer.ts [--zip <file>] [--screenshots]
 *   bun tests/e2e/installer.ts --app <unpacked dir> --url <its address>
 *
 * Unpacks the zip (built with bin/package-shared-host unless --zip names
 * one) into a temp directory and serves it with PHP's built-in server and
 * nothing in the environment, so only the .env the installer writes
 * configures it. --app and --url point at an unpacked copy someone else
 * serves instead, such as Apache with PHP-FPM.
 *
 * In Chromium: the installer's checks pass, a bad form is refused, the
 * install writes .env and the first account, which signs in as root and
 * owner. It adds a client and a project and publishes it into
 * public/crumb/, connects a scanner worker on the Scanners page, uses and
 * revokes its token, and invites a person, whose mail waits for
 * `php artisan schedule:run` as cron. A newer VERSION stands in for an
 * upload of new code: the owner is asked to update and the install state
 * moves. Last, the installer must refuse to run again: with .env in place,
 * without it, and without .env and the install state over the same database.
 *
 * SQLite unless E2E_DB_CONNECTION=mysql and E2E_DB_* name a MySQL or
 * MariaDB database it may wipe. --screenshots writes the installer steps,
 * the Scanners page and the update step at 360 and 1280 px, light and dark,
 * to evidence/release/.
 */
import { type ChildProcess, spawn, spawnSync } from 'node:child_process'
import { mkdir, mkdtemp, rename, rm, stat } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join, resolve } from 'node:path'

import { type Browser, chromium, type Page } from 'playwright'

const repo = new URL('../../', import.meta.url).pathname
const option = (name: string) => {
  const index = process.argv.indexOf(`--${name}`)
  return index > 0 ? process.argv[index + 1] : undefined
}
const shots = process.argv.includes('--screenshots') ? join(repo, 'evidence/release') : null
const owner = { name: 'Agency Owner', email: 'owner@agency.test', password: 'install-check-1' }

const work = await mkdtemp(join(tmpdir(), 'crumb-e2e-installer-'))
const external = option('url')
let root = option('app') ? resolve(option('app') ?? '') : join(work, 'crumb')
const port = external ? 0 : await freePort()
const app = external?.replace(/\/$/, '') ?? `http://127.0.0.1:${port}`

const database = process.env.E2E_DB_CONNECTION
  ? {
      connection: 'mysql',
      host: process.env.E2E_DB_HOST ?? '127.0.0.1',
      port: process.env.E2E_DB_PORT ?? '3306',
      database: process.env.E2E_DB_DATABASE ?? 'crumb_installer',
      username: process.env.E2E_DB_USERNAME ?? 'root',
      password: process.env.E2E_DB_PASSWORD ?? '',
    }
  : { connection: 'sqlite' }

// Nothing of this shell's environment reaches PHP: the .env the installer
// writes is the only configuration.
const env: Record<string, string> = {
  PATH: process.env.PATH ?? '',
  HOME: process.env.HOME ?? '',
  PHP_CLI_SERVER_WORKERS: database.connection === 'sqlite' ? '1' : '4',
}

const problems: string[] = []
const check = (ok: boolean, what: string) => {
  console.log(`${ok ? '✓' : '✗'} ${what}`)
  if (!ok) problems.push(what)
}

let server: ChildProcess | undefined
let browser: Browser | undefined

try {
  if (!option('app')) {
    const zip = option('zip') ?? (await buildZip())
    run('unzip', ['-q', resolve(zip), '-d', work], repo)
    root = join(work, 'crumb')
  }
  if (database.connection === 'mysql') wipeMysql()
  if (!external) {
    server = spawn(
      'php',
      [
        '-S',
        `127.0.0.1:${port}`,
        '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
      ],
      { cwd: join(root, 'public'), env, stdio: 'ignore', detached: true }
    )
    await until(
      () =>
        fetch(app).then(
          (r) => r.status > 0,
          () => false
        ),
      `${app} answers`
    )
  }
  browser = await chromium.launch()
  const context = await browser.newContext({ viewport: { width: 1280, height: 1000 } })
  const page = await context.newPage()

  // Step 1: the checks.
  const first = await page.goto(`${app}/projects`)
  check(
    first?.status() === 200 && (await page.locator('h1').textContent()) === 'Install crumb',
    'a fresh upload answers every path with the installer'
  )
  const failing = await page.locator('ul.checks .bad').count()
  check(failing === 0, `every check passes on this host (${failing} failing)`)
  await capture(page, 'installer-1-check')

  // Step 2: the form. A bad one first.
  await page.getByRole('link', { name: 'Continue' }).click()
  await page.waitForURL(/step=configure/)
  await capture(page, 'installer-2-settings')
  await fillForm(page, { ...owner, passwordAgain: 'something-else-2', from: '' })
  await page.getByRole('button', { name: 'Install' }).click()
  await page.locator('.error').first().waitFor()
  check(
    (await page.locator('#password-error').textContent()) === 'The two passwords differ.' &&
      (await page.locator('#mail_from-error').count()) === 1 &&
      !(await exists(join(root, '.env'))),
    'a form with differing passwords and no sender is refused and writes nothing'
  )
  await capture(page, 'installer-3-errors', 'content')

  // A form posted from elsewhere carries no matching token or a foreign origin.
  const installCookie =
    (await context.cookies()).find((c) => c.name === 'crumb_install')?.value ?? ''
  const forged = await postInstall('', 'f'.repeat(64))
  const foreign = await postInstall(installCookie, installCookie, 'https://evil.example')
  check(
    forged.status === 403 && foreign.status === 403 && !(await exists(join(root, '.env'))),
    `a post without the form's token or from another origin is refused (${forged.status}, ${foreign.status})`
  )

  // Someone who reached the address first, with a valid form but without the host's files, cannot claim the install.
  const guessed = await postInstall(installCookie, installCookie, undefined, '000000-000000-000000')
  check(
    guessed.status === 422 &&
      guessed.body.includes('This is not the setup code') &&
      !(await exists(join(root, '.env'))),
    `a form without the setup code from the host's files is refused (${guessed.status})`
  )

  // Step 3: install.
  await fillForm(page, { ...owner, passwordAgain: owner.password, from: 'crumb@agency.test' })
  await page.getByRole('button', { name: 'Install' }).click()
  await page.getByRole('heading', { name: 'crumb is installed' }).waitFor({ timeout: 60_000 })
  check(
    !(await exists(join(root, 'storage/app/setup/setup-code.txt'))),
    'the setup code is deleted once the install is done'
  )
  const cron = (await page.locator('pre').textContent()) ?? ''
  check(
    cron === `* * * * * cd ${await realRoot()} && php artisan schedule:run >> /dev/null 2>&1`,
    'the last step shows the cron line for this folder'
  )
  await capture(page, 'installer-4-done', 'content')
  const envFile = await stat(join(root, '.env'))
  check((envFile.mode & 0o777) === 0o640, '.env is written, readable by owner and group only')

  // The app answers now, and the account signs in as root and owner.
  await page.goto(`${app}/login`)
  check(
    (await page.locator('h1').first().textContent()) === 'Sign in',
    'the same address now serves the app'
  )
  await signIn(page)
  const me = await page.evaluate(async () => (await fetch('/auth/me')).json())
  check(
    me?.user?.isRoot === true && me?.user?.role === 'owner' && me?.user?.emailVerified === true,
    'the first account is a verified root owner'
  )

  // A client and a project, published into public/crumb/.
  await page.goto(`${app}/clients`)
  await page.getByRole('button', { name: 'Add client' }).click()
  const clientDialog = page.getByRole('dialog')
  await clientDialog.getByLabel('Name').fill('Fixture client')
  await clientDialog.getByRole('button', { name: 'Add client' }).click()
  await clientDialog.waitFor({ state: 'detached' })
  await page.goto(`${app}/projects`)
  await page.getByRole('button', { name: 'New project' }).click()
  const create = page.getByRole('dialog')
  await create.getByLabel('Name').fill('Fixture shop')
  await create.getByLabel('Domains').fill('shop.localhost')
  await create.getByRole('button', { name: 'New project' }).click()
  await page.waitForURL(/\/projects\/[0-9a-z]{26}/i)
  const projectUrl = page.url().split('?')[0] ?? ''
  const key =
    (await page.locator('pre code').first().textContent())?.match(/p_([a-z0-9]+)\.js/)?.[1] ?? ''
  await page.goto(`${projectUrl}/settings`)
  await page.getByLabel('Privacy policy').fill('https://shop.localhost/privacy')
  await page.getByRole('button', { name: 'Save', exact: true }).click()
  await page.getByText('Settings saved').waitFor()
  await page.goto(projectUrl)
  await page.getByRole('button', { name: 'Review and publish' }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'Publish version 1' }).click()
  await page.locator('[data-publish-result]').getByText('Version 1 is live').waitFor()
  const served = await until(
    () =>
      fetch(`${app}/crumb/p_${key}.js`)
        .then((r) => r.text())
        .then(
          (body) => (body.includes(`"project":"${key}"`) ? body : ''),
          () => ''
        ),
    'the published pointer'
  ).catch(() => '')
  check(
    (await exists(join(root, `public/crumb/p_${key}.js`))) && served.includes(`"project":"${key}"`),
    `the project is published into public/crumb/ and served from ${app}/crumb/`
  )

  // The Scanners page: connect a worker, use its token, revoke it.
  await page.goto(`${app}/settings/scanners`)
  await page.getByText('No worker is connected yet').waitFor()
  await capture(page, 'scanners-1-empty')
  await page.getByRole('button', { name: 'Connect a worker' }).click()
  const scannerDialog = page.getByRole('dialog')
  await scannerDialog.getByLabel('Name').fill('github')
  await scannerDialog.getByRole('button', { name: 'Connect' }).click()
  const token = await scannerDialog.getByLabel('CRUMB_SCANNER_TOKEN').inputValue()
  const shownUrl = await scannerDialog.getByLabel('CRUMB_URL', { exact: true }).inputValue()
  const secret = await scannerDialog.getByLabel('CRUMB_SCANNER_SECRET').inputValue()
  await capture(page, 'scanners-2-connected', async (take, label) => {
    await take.goto(`${app}/settings/scanners`, { waitUntil: 'networkidle' })
    await take.getByRole('button', { name: 'Connect a worker' }).click()
    await take.getByRole('dialog').getByLabel('Name').fill(`office-${label}`)
    await take.getByRole('dialog').getByRole('button', { name: 'Connect' }).click()
    await take.getByRole('dialog').getByLabel('CRUMB_SCANNER_TOKEN').waitFor()
  })
  const pull = await fetch(`${app}/api/scanner/jobs`, {
    headers: { authorization: `Bearer ${token}`, accept: 'application/json' },
  })
  check(
    shownUrl === app && /^[0-9a-f]{64}$/.test(secret) && [200, 204].includes(pull.status),
    `the shown token pulls jobs (${pull.status}) and the URL and secret are what the worker needs`
  )
  await scannerDialog.getByRole('button', { name: 'Done' }).click()
  await page.getByText('github', { exact: true }).waitFor()
  await capture(page, 'scanners-3-list')
  await page.getByRole('button', { name: 'Revoke github' }).click()
  await page.getByRole('alertdialog').getByRole('button', { name: 'Revoke' }).click()
  await page.getByText('github', { exact: true }).waitFor({ state: 'detached' })
  const revoked = await fetch(`${app}/api/scanner/jobs`, {
    headers: { authorization: `Bearer ${token}`, accept: 'application/json' },
  })
  check(revoked.status === 401, `a revoked token is refused (${revoked.status})`)

  // Cron: the client's person accepts the mailed invite, and the owner's
  // "invite accepted" notification waits in the jobs table for schedule:run.
  const log = join(root, 'storage/logs/laravel.log')
  const before = await size(log)
  await page.goto(`${app}/clients`)
  await page.getByRole('button', { name: 'Open Fixture client' }).click()
  const invite = page.getByRole('dialog')
  await invite.getByLabel('Invite by email').fill('person@client.test')
  await invite.getByRole('button', { name: 'Send invite' }).click()
  await page.getByText('Invite sent').waitFor()
  const link = await until(
    async () =>
      (await since(log, before)).match(/\/invites\/[0-9A-Za-z]+\?token=[0-9A-Za-z]+/)?.[0],
    'the invite mail'
  )
  const person = await browser.newContext()
  const accepting = await person.newPage()
  await accepting.goto(`${app}${link}`)
  await accepting.locator('#name').fill('Client Person')
  await accepting.locator('#password').fill('client-check-2')
  await accepting.locator('#password_confirmation').fill('client-check-2')
  await accepting.getByRole('button', { name: 'Accept invitation' }).click()
  await accepting.waitForURL(`${app}/`)
  await person.close()
  const queued = await count('jobs')
  const cronRun = spawnSync('php', ['artisan', 'schedule:run'], {
    cwd: root,
    env,
    encoding: 'utf8',
  })
  check(
    queued > 0 &&
      cronRun.status === 0 &&
      (await count('jobs')) === 0 &&
      (await count('notifications')) === 1,
    `the owner's notification waited in the queue (${queued} job) until \`php artisan schedule:run\` ran it`
  )

  // An upload of new code: the owner is asked, the install state moves.
  await Bun.write(join(root, 'VERSION'), 'e2e-upgrade\n')
  await page.goto(`${app}/`)
  await page.waitForURL(`${app}/upgrade`)
  await page.getByRole('button', { name: 'Update the database' }).waitFor()
  await capture(page, 'upgrade-1-asked')
  await page.getByRole('button', { name: 'Update the database' }).click()
  await page.getByRole('alertdialog').getByRole('button', { name: 'Update the database' }).click()
  await page.waitForURL(`${app}/`)
  const state = JSON.parse(
    await Bun.file(join(root, 'storage/app/setup/install-state.json')).text()
  ) as {
    app_version: string
  }
  check(state.app_version === 'e2e-upgrade', 'after the upload the owner ran the update')

  // The installer never runs again.
  const people = await accounts()
  const cookie = (await context.cookies()).find((c) => c.name === 'crumb_install')?.value ?? ''
  const replay = await postInstall(cookie)
  check(
    replay.status !== 200 &&
      !replay.body.includes('crumb is installed') &&
      (await accounts()) === people,
    `with .env in place the installer is gone; a replayed install answers ${replay.status}`
  )

  await rename(join(root, '.env'), join(work, 'env.saved'))
  const withoutEnv = await postInstall(cookie)
  check(
    withoutEnv.status === 409 &&
      withoutEnv.body.includes('crumb is installed already') &&
      !(await exists(join(root, '.env'))),
    'without .env, the install state refuses it (409) and nothing is written'
  )

  await page.setContent(withoutEnv.body)
  await capture(page, 'installer-6-locked', 'content')

  const statePath = join(root, 'storage/app/setup/install-state.json')
  await rename(statePath, join(work, 'state.saved'))
  const blank = await postInstall(cookie)
  check(
    blank.status === 422 &&
      blank.body.includes('This database holds a crumb install already') &&
      !(await exists(join(root, '.env'))),
    'without .env and the install state, the database with accounts refuses it'
  )
  await page.setContent(blank.body)
  await capture(page, 'installer-5-refused', 'content')
  await rename(join(work, 'state.saved'), statePath)
  await rename(join(work, 'env.saved'), join(root, '.env'))
  check((await accounts()) === people, `the install still has its ${people} accounts and no other`)

  const logged = await Bun.file(log).text()
  check(!/\.(ERROR|CRITICAL|ALERT|EMERGENCY):/.test(logged), 'the log holds no error')
} finally {
  await browser?.close()
  if (server?.pid) process.kill(-server.pid)
  await rm(work, { recursive: true, force: true })
}

console.log(
  problems.length ? `\n✗ ${problems.length} problem(s)` : '\n✓ installer end to end green'
)
process.exit(problems.length ? 1 : 0)

async function fillForm(
  page: Page,
  values: typeof owner & { passwordAgain: string; from: string }
): Promise<void> {
  await page.locator('#setup_code').fill(await setupCode())
  await page.locator('#app_url').fill(app)
  if (database.connection === 'mysql') {
    await page.getByText('MySQL or MariaDB').click()
    await page.locator('#db_host').fill(database.host ?? '')
    await page.locator('#db_port').fill(database.port ?? '')
    await page.locator('#db_database').fill(database.database ?? '')
    await page.locator('#db_username').fill(database.username ?? '')
    await page.locator('#db_password').fill(database.password ?? '')
  } else {
    await page.getByText('SQLite file').click()
  }
  await page.getByText('No mail, log only').click()
  await page.locator('#mail_from').fill(values.from)
  await page.locator('#name').fill(values.name)
  await page.locator('#email').fill(values.email)
  await page.locator('#password').fill(values.password)
  await page.locator('#password_confirmation').fill(values.passwordAgain)
}

/** The code the installer wrote into the app folder, which the operator reads over FTP. */
async function setupCode(): Promise<string> {
  const file = Bun.file(join(root, 'storage/app/setup/setup-code.txt'))
  return (await file.exists()) ? (await file.text()).trim() : ''
}

/** Posts a complete install form, by default with the browser's installer cookie as its token and the real setup code. */
async function postInstall(
  cookie: string,
  token = cookie,
  origin?: string,
  code?: string
): Promise<{ status: number; body: string }> {
  const form = new URLSearchParams({
    _token: token,
    setup_code: code ?? (await setupCode()),
    app_url: app,
    db_connection: database.connection,
    db_host: database.host ?? '',
    db_port: database.port ?? '',
    db_database: database.database ?? '',
    db_username: database.username ?? '',
    db_password: database.password ?? '',
    mail_mailer: 'log',
    mail_from: 'crumb@agency.test',
    name: 'Someone Else',
    email: 'someone@else.test',
    password: 'take-over-1234',
    password_confirmation: 'take-over-1234',
  })
  const response = await fetch(`${app}/?step=configure`, {
    method: 'POST',
    headers: {
      ...(cookie ? { cookie: `crumb_install=${cookie}` } : {}),
      ...(origin ? { origin } : {}),
      'content-type': 'application/x-www-form-urlencoded',
    },
    body: form,
    redirect: 'manual',
  })
  return { status: response.status, body: await response.text() }
}

async function signIn(page: Page): Promise<void> {
  await page.locator('#email').fill(owner.email)
  await page.locator('#password').fill(owner.password)
  await page.getByRole('button', { name: 'Sign in', exact: true }).click()
  await page.waitForURL(`${app}/`)
}

type Take = 'live' | 'content' | ((take: Page, label: string) => Promise<void>)

/**
 * One page in four takes: 360 and 1280 px, light and dark, with the same
 * cookies. `live` loads the page's URL again, `content` copies a page that
 * came from a POST (the installer's carry their CSS), and a function draws
 * the take itself.
 */
async function capture(page: Page, name: string, how: Take = 'live'): Promise<void> {
  if (!shots || !browser) return
  await mkdir(shots, { recursive: true })
  const html = how === 'content' ? await page.content() : ''
  const cookies = await page.context().cookies()
  for (const width of [360, 1280]) {
    for (const scheme of ['light', 'dark'] as const) {
      const take = await browser.newContext({
        viewport: { width, height: width === 360 ? 780 : 900 },
        colorScheme: scheme,
      })
      await take.addCookies(cookies)
      const shot = await take.newPage()
      if (how === 'content') await shot.setContent(html)
      else if (how === 'live') await shot.goto(page.url(), { waitUntil: 'networkidle' })
      else await how(shot, `${width}-${scheme}`)
      await shot.waitForTimeout(400)
      await shot.screenshot({ path: join(shots, `${name}-${width}-${scheme}.png`), fullPage: true })
      await take.close()
    }
  }
}

async function buildZip(): Promise<string> {
  run('bin/package-shared-host', ['e2e'], repo)
  return join(repo, 'dist/crumb-e2e.zip')
}

function wipeMysql(): void {
  const args = [
    `-h${database.host}`,
    `-P${database.port}`,
    `-u${database.username}`,
    ...(database.password ? [`-p${database.password}`] : []),
    '-e',
    `DROP DATABASE IF EXISTS \`${database.database}\`; CREATE DATABASE \`${database.database}\``,
  ]
  run('mysql', args, repo)
}

async function accounts(): Promise<number> {
  return count('users')
}

async function count(table: string): Promise<number> {
  const child = spawnSync(
    'php',
    ['artisan', 'tinker', '--execute', `echo DB::table('${table}')->count();`],
    { cwd: root, env, encoding: 'utf8' }
  )
  return Number(child.stdout.trim().split('\n').at(-1))
}

async function realRoot(): Promise<string> {
  return spawnSync('php', ['-r', 'echo realpath($argv[1]);', root], { encoding: 'utf8' }).stdout
}

async function exists(path: string): Promise<boolean> {
  return stat(path).then(
    () => true,
    () => false
  )
}

async function size(path: string): Promise<number> {
  return (await exists(path)) ? (await Bun.file(path).text()).length : 0
}

async function since(path: string, offset: number): Promise<string> {
  // The log mailer writes the raw message: quoted-printable, HTML escaped.
  return (await Bun.file(path).text())
    .slice(offset)
    .replace(/=\r?\n/g, '')
    .replaceAll('=3D', '=')
    .replaceAll('&amp;', '&')
}

function run(command: string, args: string[], cwd: string): void {
  const child = spawnSync(command, args, { cwd, encoding: 'utf8' })
  if (child.status !== 0) {
    throw new Error(`${command} exited with ${child.status}: ${child.stderr}${child.stdout}`)
  }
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
