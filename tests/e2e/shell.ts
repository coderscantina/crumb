/**
 * End to end: the app shell. The scope steps, a project as a place, the
 * settings area and the command palette, driven in Chromium.
 *
 *   bun run build && bun tests/e2e/shell.ts [--screenshots]
 *
 * Boots the app in shared-host mode on SQLite with the dev seed plus
 * tests/e2e/shell-seed.php, then checks: the scope steps list the teams, the
 * clients and the projects; the project step filters by typing, opens a
 * project on Enter and closes on Escape;
 * the project and its section are in the URL and survive a reload, back and
 * forward; old `?tab=` and `/account` links still land; a member and a
 * client's person see only what their role allows; the palette finds a
 * project and a section; a phone gets the drawer. With --screenshots, the
 * shell is shot at 360, 768 and 1280 px in light and dark into
 * evidence/ux/shell/.
 */
import { type ChildProcess, spawn } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { mkdir, mkdtemp, rm } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join } from 'node:path'

import { type Browser, type BrowserContext, chromium, type Page } from 'playwright'

const root = new URL('../../', import.meta.url).pathname
const shots = process.argv.includes('--screenshots')
const APP_PORT = 8799
const app = `http://127.0.0.1:${APP_PORT}`

const work = await mkdtemp(join(tmpdir(), 'crumb-e2e-'))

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
  CRUMB_PUBLISH_ROOT: join(work, 'published'),
  // One worker: SQLite without a busy timeout fails a write that meets
  // another, which a shared host on MySQL never sees.
  PHP_CLI_SERVER_WORKERS: '1',
}

const problems: string[] = []
const check = (ok: boolean, what: string) => {
  console.log(`${ok ? '✓' : '✗'} ${what}`)
  if (!ok) problems.push(what)
}

await mkdir(env.CRUMB_PUBLISH_ROOT)
await Bun.write(env.DB_DATABASE, '')
await run(['php', 'artisan', 'migrate:fresh', '--seed', '--force'])
await run(['php', 'artisan', 'tinker', `--execute=require '${root}tests/e2e/shell-seed.php';`])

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

  const owner = await signedIn(browser, 'owner')
  const page = await owner.newPage()
  const teamStep = page.getByRole('button', { name: /^Team:/ })
  const clientStep = page.getByRole('button', { name: /^Client:/ })
  const selector = page.getByRole('button', { name: /^Project:/ })
  const search = page.getByPlaceholder('Find a project…')
  const sidebar = page.locator('#app-sidebar')
  const options = page.getByRole('option')

  // The scope steps: each its own list, the project step filters by typing.
  await page.goto(`${app}/projects`)
  await teamStep.click()
  await options.filter({ hasText: 'Werkstatt Süd' }).waitFor()
  await page.keyboard.press('Escape')
  // The closing list fades out; the next step must not count its rows.
  await page.waitForFunction(() => document.querySelector('[role="option"]') === null)
  await clientStep.click()
  await options.filter({ hasText: 'Hafenkino' }).waitFor()
  check(
    (await options.filter({ hasText: 'Alpenrad Verleih' }).count()) === 1 &&
      (await options.filter({ hasText: 'Add client' }).count()) === 1,
    'the team step lists the teams, the client step every client and Add client'
  )
  await page.keyboard.press('Escape')
  // The closing list fades out; the next step must not count its rows.
  await page.waitForFunction(() => document.querySelector('[role="option"]') === null)
  await selector.click()
  await search.waitFor()
  await options.filter({ hasText: 'Buchungsportal' }).waitFor()
  check(
    (await options.filter({ hasText: 'Filialfinder' }).count()) === 1 &&
      (await options.filter({ hasText: 'New project' }).count()) === 1 &&
      (await options.filter({ hasText: 'Hafenkino' }).count()) === 0,
    'the project step lists every project under its client and New project'
  )
  await page.keyboard.type('filial')
  await page.waitForTimeout(150)
  const filtered = await options.allTextContents()
  check(
    filtered.length === 1 &&
      filtered[0]?.includes('Filialfinder') === true &&
      (await page.getByRole('listbox').getByText('Bäckerei Sonnleitner').count()) === 1,
    `typing filters to the matching project, under its client (${filtered.length} option)`
  )
  await page.keyboard.press('Escape')
  await search.waitFor({ state: 'hidden' })
  // Focus comes back once the closing popover has left the DOM.
  await page.waitForFunction(
    () => document.activeElement?.getAttribute('aria-label')?.startsWith('Project:') === true
  )
  check(true, 'Escape closes the project step and returns focus to it')

  await page.keyboard.press('Enter')
  await search.waitFor()
  await page.keyboard.type('filial')
  await page.waitForTimeout(150)
  await page.keyboard.press('Enter')
  await page.waitForURL(/\/projects\/[0-9a-z]{26}$/i)
  const projectUrl = page.url()
  await sidebar.getByRole('link', { name: 'Services' }).waitFor()
  check(
    (await selector.textContent())?.includes('Filialfinder') === true &&
      (await clientStep.textContent())?.includes('Bäckerei Sonnleitner') === true,
    'Enter opens the first hit, and the steps name its client and the project'
  )

  // A project is a place: sections are routes, in the sidebar.
  await sidebar.getByRole('link', { name: 'Services' }).click()
  await page.waitForURL(`${projectUrl}/services`)
  await page.getByRole('heading', { level: 1, name: 'Services' }).waitFor()
  check(
    (await sidebar.locator('a[aria-current="page"]').textContent())?.trim() === 'Services' &&
      (await sidebar.getByRole('link', { name: 'Clients' }).count()) === 0,
    'the sidebar lists the project sections and marks the open one'
  )
  await page.reload()
  await page.getByRole('heading', { level: 1, name: 'Services' }).waitFor()
  check(page.url() === `${projectUrl}/services`, 'the section survives a reload')
  await sidebar.getByRole('link', { name: 'Theme' }).click()
  await page.waitForURL(`${projectUrl}/theme`)
  await page.goBack()
  await page.waitForURL(`${projectUrl}/services`)
  await page.goForward()
  await page.waitForURL(`${projectUrl}/theme`)
  check(true, 'back and forward move between sections')

  // Switching project keeps the section.
  await selector.click()
  await search.waitFor()
  // The open project's client narrows the list to its projects.
  check(
    (await options.allTextContents()).every((label) =>
      /Filialfinder|Onlineshop|New project/.test(label)
    ),
    "the project step lists the open project's client only"
  )
  await page.keyboard.press('ArrowDown')
  await page.keyboard.press('Enter')
  await page.waitForURL(/\/projects\/[0-9a-z]{26}\/theme$/i)
  check(
    (await selector.textContent())?.includes('Onlineshop') === true,
    'arrow keys pick a row, and choosing another project keeps the open section'
  )
  await selector.click()
  await search.waitFor()
  check(
    (await page.getByRole('option').first().textContent())?.includes('Filialfinder') === true,
    'the project opened before is offered first, as recent'
  )
  await page.keyboard.press('Escape')

  // Old links.
  await page.goto(`${projectUrl}?tab=scans`)
  await page.waitForURL(`${projectUrl}/scans`)
  await page.goto(`${app}/account/security`)
  await page.waitForURL(`${app}/settings/security`)
  await page.goto(`${app}/users`)
  await page.waitForURL(`${app}/settings/users`)
  check(true, 'links from before the move (?tab=, /account, /users) still land')

  // The projects list: search, sort and the segments live in the URL.
  // The project's own link is the one in a row's first cell; a row may link
  // to its scans and its texts too, once those answers have arrived.
  const projectNames = () => page.locator('tbody tr td:first-child a').allTextContents()
  await page.goto(`${app}/projects`)
  await page.getByRole('link', { name: 'Filialfinder' }).waitFor()
  await page.getByPlaceholder('Search projects, domains and clients…').fill('sonnleitner')
  await page.waitForURL(/\/projects\?q=sonnleitner$/)
  await page.getByRole('link', { name: 'Buchungsportal' }).waitFor({ state: 'detached' })
  const found = await projectNames()
  check(
    found.join() === 'Filialfinder,Onlineshop',
    `searching the list finds projects by their client, and the URL holds the term (${found.join()})`
  )
  await page.goto(`${app}/projects?sort=-name&status=draft`)
  await page.getByRole('link', { name: 'Onlineshop' }).waitFor()
  const sorted = await projectNames()
  check(
    sorted.length === 6 &&
      sorted[0] === 'Onlineshop' &&
      (await page.getByRole('tab', { name: /Not published/ }).getAttribute('aria-selected')) ===
        'true',
    'a linked list opens sorted and on its segment'
  )
  await page.getByRole('checkbox', { name: 'Select Onlineshop' }).check()
  await page.getByRole('checkbox', { name: 'Select Filialfinder' }).check()
  await page.getByRole('button', { name: 'Scan now' }).click()
  await page.getByText('Scans started for 2 projects.').waitFor()
  check(
    (await page.getByRole('checkbox', { checked: true }).count()) === 0,
    'ticked projects are scanned together, and the selection clears'
  )

  // A client opens as a panel, by its URL too, and its people are invited there.
  await page.goto(`${app}/clients`)
  await page.getByRole('button', { name: 'Open Alpenrad Verleih' }).click()
  await page.waitForURL(/\/clients\?open=[0-9a-z]{26}$/i)
  const panel = page.getByRole('dialog')
  await panel.getByLabel('Invite by email').fill('verleih@alpenrad.example')
  await panel.getByRole('button', { name: 'Send invite' }).click()
  await panel.getByText('verleih@alpenrad.example').waitFor()
  await page.reload()
  await page.getByRole('dialog').getByText('Invited, link expires').waitFor()
  await page.keyboard.press('Escape')
  await page.waitForURL(`${app}/clients`)
  check(
    (await page.getByRole('row').filter({ hasText: 'Alpenrad Verleih' }).textContent())?.includes(
      '1 invited'
    ) === true,
    "a client's panel survives a reload, invites a person and the list says so"
  )
  await page.goto(`${app}/settings/users`)
  await page
    .getByRole('row')
    .filter({ hasText: 'verleih@alpenrad.example' })
    .getByRole('link', { name: 'Alpenrad Verleih' })
    .click()
  await page.waitForURL(/\/clients\?open=[0-9a-z]{26}$/i)
  check(true, 'the users list names the client of an invited person and leads back to it')

  // The client step narrows the projects list, in the URL.
  await page.goto(`${app}/projects`)
  await clientStep.click()
  await page.getByPlaceholder('Find a client…').waitFor()
  await page.getByRole('option', { name: 'Bäckerei Sonnleitner' }).click()
  await page.waitForURL(/\/projects\?client=[0-9a-z]{26}$/i)
  await page.getByRole('link', { name: 'Filialfinder' }).waitFor()
  // The full list stays up until the narrowed one arrives.
  await page.getByRole('link', { name: 'Buchungsportal' }).waitFor({ state: 'detached' })
  check(
    (await page.getByRole('row').count()) === 3 &&
      (await clientStep.textContent())?.includes('Bäckerei Sonnleitner') === true,
    'choosing a client lists its projects only, and the URL holds the client'
  )

  // Settings: its own navigation, each page behind its ability.
  await sidebar.getByRole('link', { name: 'Settings' }).click()
  await page.waitForURL(`${app}/settings/profile`)
  const ownerSettings = await sidebar.getByRole('link').allTextContents()
  check(
    ['Profile', 'Team details', 'Users', 'Webhooks', 'Branding'].every((name) =>
      ownerSettings.some((label) => label.trim() === name)
    ) && !ownerSettings.some((label) => label.trim() === 'Scanners'),
    'an owner gets the account and team settings, and not the installation pages'
  )
  await sidebar.getByRole('link', { name: 'Team details' }).click()
  await page.getByLabel('Team name').fill('Studio Nordlicht GmbH')
  await page.getByRole('button', { name: 'Save', exact: true }).click()
  await page.getByText('Team saved.').waitFor()
  check(
    (await teamStep.textContent())?.includes('Studio Nordlicht GmbH') === true,
    'renaming the team shows in the team step at once'
  )
  await sidebar.getByRole('link', { name: 'Back to the app' }).click()
  await page.waitForURL(/\/projects\?client=/)
  check(true, 'leaving settings returns to the page the user came from')

  // The command palette knows projects and sections.
  await page.goto(`${projectUrl}/services`)
  await page.getByRole('heading', { level: 1, name: 'Services' }).waitFor()
  await page.keyboard.press('ControlOrMeta+k')
  await page.getByPlaceholder('Search projects, pages and commands…').fill('scans')
  await page.keyboard.press('Enter')
  await page.waitForURL(`${projectUrl}/scans`)
  await page.keyboard.press('ControlOrMeta+k')
  await page.getByPlaceholder('Search projects, pages and commands…').fill('onlineshop')
  await page.keyboard.press('Enter')
  await page.waitForURL(/\/projects\/[0-9a-z]{26}\/scans$/i)
  check(
    page.url() !== `${projectUrl}/scans`,
    'the palette opens a section of this project and another project by name'
  )

  // A member: no team settings, no people.
  const member = await signedIn(browser, 'member')
  const memberPage = await member.newPage()
  await memberPage.goto(`${app}/settings`)
  await memberPage.waitForURL(`${app}/settings/profile`)
  const memberSettings = await memberPage
    .locator('#app-sidebar')
    .getByRole('link')
    .allTextContents()
  await memberPage.goto(`${app}/settings/team`)
  await memberPage.waitForURL(/\/access-denied/)
  check(
    !memberSettings.some((label) =>
      ['Team details', 'Users', 'Webhooks', 'Branding'].includes(label.trim())
    ),
    'a member sees only their own account in settings, and the team page refuses them'
  )
  await member.close()

  // A client's person: their client and its projects, nothing beside it.
  const client = await signedIn(browser, 'client')
  const clientPage = await client.newPage()
  await clientPage.goto(`${app}/projects`)
  await clientPage.getByRole('button', { name: /^Project:/ }).click()
  await clientPage.getByPlaceholder('Find a project…').waitFor()
  await clientPage.getByRole('option').filter({ hasText: 'Demo shop' }).waitFor()
  const clientOptions = await clientPage.getByRole('option').allTextContents()
  check(
    clientOptions.some((label) => label.includes('Demo shop')) &&
      (await clientPage.getByRole('button', { name: /^Client:/ }).count()) === 0 &&
      !clientOptions.some((label) =>
        /Sonnleitner|Alpenrad|Hafenkino|New project|Add client/.test(label)
      ),
    "a client's person sees their own client and its projects, and no create action"
  )
  await clientPage.keyboard.press('Escape')
  await clientPage.goto(projectUrl)
  await clientPage.getByText('Project not found').waitFor()
  check(true, "another client's project reads as not found, with the shell still usable")
  await client.close()

  // A phone: the drawer holds the navigation of the place.
  const phone = await signedIn(browser, 'owner', 'light', 360)
  const phonePage = await phone.newPage()
  await phonePage.goto(`${projectUrl}/services`)
  await phonePage.getByRole('heading', { level: 1, name: 'Services' }).waitFor()
  await phonePage.getByRole('button', { name: 'Menu', exact: true }).click()
  const drawer = phonePage.getByRole('dialog')
  await drawer.getByRole('link', { name: 'Scans' }).click()
  await phonePage.waitForURL(`${projectUrl}/scans`)
  await drawer.waitFor({ state: 'hidden' })
  const overflow = await phonePage.evaluate(
    () => document.documentElement.scrollWidth - document.documentElement.clientWidth
  )
  check(
    overflow <= 0,
    `at 360 px the drawer navigates and the page has no sideways scroll (${overflow}px)`
  )
  await phone.close()

  // Every tab of the phone's bar reads in full at 360 px, in English and German, in every place.
  const cut: string[] = []
  const names: string[] = []
  for (const locale of ['en-GB', 'de-DE']) {
    const context = await signedIn(browser, 'owner', 'light', 360, locale)
    const tabsPage = await context.newPage()
    for (const path of ['/', projectUrl.replace(app, ''), '/settings/profile']) {
      await tabsPage.goto(`${app}${path}`)
      const bar = tabsPage.locator(
        'nav[aria-label="Quick navigation"], nav[aria-label="Schnellnavigation"]'
      )
      // The place's own tabs, with the page it opened marked, not the team's while the route resolves.
      await bar.locator('[data-tab][aria-current="page"]').waitFor()
      for (const tab of await bar.locator('a, button').all()) {
        const label = tab.locator('span').last()
        const [width, room] = await label.evaluate((span) => [span.scrollWidth, span.clientWidth])
        const visible = (await label.innerText()).trim()
        const name = (await tab.getAttribute('aria-label')) ?? visible
        names.push(name === visible ? visible : `${visible} (${name})`)
        if ((width ?? 0) > (room ?? 0)) cut.push(`${locale} ${path}: ${visible}`)
      }
    }
    await context.close()
  }
  check(
    cut.length === 0 &&
      names.includes('Services') &&
      names.includes('Dienste') &&
      names.includes('Records (Consent records)') &&
      names.includes('Nachweise (Einwilligungen)') &&
      names.includes('Mitteilungen (Benachrichtigungen)'),
    `no tab label is cut off at 360 px; long names keep their full accessible name (${cut.join(', ') || [...new Set(names)].join(', ')})`
  )

  await owner.close()

  if (shots) await screenshots(browser, projectUrl)
} finally {
  await browser?.close()
  if (server.pid) process.kill(-server.pid)
  await rm(work, { recursive: true, force: true })
}

console.log(problems.length ? `\n✗ ${problems.length} problem(s)` : '\n✓ the shell works')
process.exit(problems.length ? 1 : 0)

async function signedIn(
  browser: Browser,
  role: string,
  colorScheme: 'light' | 'dark' = 'light',
  width = 1280,
  locale = 'en-GB'
): Promise<BrowserContext> {
  const context = await browser.newContext({
    colorScheme,
    viewport: { width, height: width < 500 ? 780 : 900 },
    locale,
  })
  const page = await context.newPage()
  await page.goto(`${app}/dev/login/${role}`)
  await page.waitForURL(`${app}/`)
  await page.close()
  return context
}

async function screenshots(browser: Browser, projectUrl: string): Promise<void> {
  const out = join(root, 'evidence/ux/shell')
  await mkdir(out, { recursive: true })

  const settle = async (page: Page) => {
    await page.waitForLoadState('networkidle')
    await page.waitForTimeout(400)
  }

  for (const scheme of ['light', 'dark'] as const) {
    for (const width of [360, 768, 1280]) {
      const context = await signedIn(browser, 'owner', scheme, width)
      const page = await context.newPage()
      const shot = (name: string) =>
        page.screenshot({ path: join(out, `${name}-${width}-${scheme}.png`) })

      await page.goto(`${app}/projects`)
      await settle(page)
      await shot('shell')

      await page.getByRole('button', { name: /^Project:/ }).click()
      await page.getByPlaceholder('Find a project…').waitFor()
      await page.waitForTimeout(300)
      await shot('selector')
      await page.keyboard.type('son')
      await page.waitForTimeout(300)
      await shot('selector-search')
      await page.keyboard.press('Escape')

      await page.goto(`${projectUrl}/services`)
      await settle(page)
      await shot('project-services')
      await page.goto(projectUrl)
      await settle(page)
      await shot('project-overview')

      await page.goto(`${app}/settings/profile`)
      await settle(page)
      await shot('settings-profile')
      await page.goto(`${app}/settings/users`)
      await settle(page)
      await shot('settings-users')
      await page.goto(`${app}/settings/team`)
      await settle(page)
      await shot('settings-team')

      if (width < 1024) {
        await page.goto(`${projectUrl}/services`)
        await settle(page)
        await page.getByRole('button', { name: 'Menu', exact: true }).click()
        await page.getByRole('dialog').waitFor()
        await page.waitForTimeout(400)
        await shot('drawer')
        await page.keyboard.press('Escape')
      }

      await page.goto(`${projectUrl}/services`)
      await settle(page)
      await page.keyboard.press('ControlOrMeta+k')
      await page.getByPlaceholder('Search projects, pages and commands…').waitFor()
      await page.waitForTimeout(300)
      await shot('palette')

      await context.close()
    }
  }
  console.log(`✓ screenshots in ${out}`)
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
