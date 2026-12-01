/**
 * End to end: the dashboard and a project's statistics on the demo data.
 *
 *   bun run build && bun tests/e2e/dashboard.ts [--screenshots]
 *
 * Boots the app in shared-host mode on SQLite with the dev seed and the demo
 * seeder (database/seeders/DemoSeeder.php): three clients, six projects in
 * different states and generated consent records. The agency's owner must
 * see every client's numbers and the projects that need someone; a client's
 * person only their own client's. Every figure is checked against the
 * database, and the links must lead to the place they name. With
 * --screenshots, the team dashboard, a client's dashboard and a project's
 * statistics are shot at 360, 768 and 1280 px in light and dark into
 * evidence/ux/dashboard/.
 */
import { Database } from 'bun:sqlite'
import { type ChildProcess, spawn } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { mkdir, mkdtemp, rm } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join } from 'node:path'

import { type Browser, type BrowserContext, chromium, type Locator, type Page } from 'playwright'

const root = new URL('../../', import.meta.url).pathname
const shots = process.argv.includes('--screenshots')
const APP_PORT = await freePort()
const app = `http://127.0.0.1:${APP_PORT}`

const work = await mkdtemp(join(tmpdir(), 'crumb-e2e-dashboard-'))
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
  CRUMB_PUBLISH_URL: `${app}/crumb`,
  PHP_CLI_SERVER_WORKERS: '1',
  DEMO_RECORDS: '40000',
  DEMO_DAYS: '400',
}

const problems: string[] = []
const check = (ok: boolean, what: string) => {
  console.log(`${ok ? '✓' : '✗'} ${what}`)
  if (!ok) problems.push(what)
}

await mkdir(env.CRUMB_PUBLISH_ROOT)
await Bun.write(env.DB_DATABASE, '')
await run(['php', 'artisan', 'migrate:fresh', '--seed', '--force'])
await run(['php', 'artisan', 'db:seed', '--class=DemoSeeder', '--force'])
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

  // What the pages must show, read from the database: the last 30 UTC days.
  const db = new Database(env.DB_DATABASE)
  const since = new Date(Date.now() - 29 * 86_400_000).toISOString().slice(0, 10)
  const raw = db.query<{ n: number }, []>('select count(*) as n from consent_records').get()?.n
  const rolled = db
    .query<{ n: number }, []>(
      "select sum(records) as n from consent_daily_stats where dimension = 'total'"
    )
    .get()?.n
  // A project with a dozen choices, all rejected: too few to stand out as the lowest opt-in rate.
  db.run(
    `insert into consent_daily_stats (team_id, project_id, dimension, day, segment, records, accepted, rejected, gpc)
     select team_id, id, 'total', ?, '', 12, 0, 12, 0 from projects where name = 'Sommer Kinderpraxis'`,
    [new Date().toISOString().slice(0, 10)]
  )
  const counted = (where: string) =>
    db
      .query<{ records: number; rejected: number }, [string]>(
        `select coalesce(sum(s.records), 0) as records, coalesce(sum(s.rejected), 0) as rejected
           from consent_daily_stats s join projects p on p.id = s.project_id join clients c on c.id = p.client_id
          where s.dimension = 'total' and s.day >= ? and ${where}`
      )
      .get(since) ?? { records: 0, rejected: 0 }
  const team = counted('1 = 1')
  const demoClient = counted("c.name = 'Demo client'")
  const bikes = counted("p.name = 'Alpenrad Bikes'")
  const bikesId =
    db.query<{ id: string }, []>("select id from projects where name = 'Alpenrad Bikes'").get()
      ?.id ?? ''
  // Per project, for the outlier the rate tiles name: under 100 choices a project does not compete.
  const perProject = db
    .query<{ name: string; records: number; rejected: number }, [string]>(
      `select p.name as name, coalesce(sum(s.records), 0) as records, coalesce(sum(s.rejected), 0) as rejected
         from projects p left join consent_daily_stats s on s.project_id = p.id and s.dimension = 'total' and s.day >= ?
        group by p.id`
    )
    .all(since)
  const comparable = perProject
    .filter((row) => row.records >= 100)
    .toSorted((a, b) => a.rejected / a.records - b.rejected / b.records)
  const outlier = comparable.at(-1)
  const demoProjects = db
    .query<{ name: string }, []>(
      "select p.name as name from projects p join clients c on c.id = p.client_id where c.name = 'Demo client'"
    )
    .all()
    .map((row) => row.name)
  db.close()
  check(
    raw === rolled && (raw ?? 0) > 0,
    `the rollup counted every record once (${rolled} of ${raw})`
  )

  const number = new Intl.NumberFormat('en-GB')
  const percent = (totals: { records: number; rejected: number }) =>
    new Intl.NumberFormat('en-GB', { style: 'percent', maximumFractionDigits: 1 }).format(
      (totals.records - totals.rejected) / totals.records
    )

  // The agency: every client's projects.
  const agency = await signedIn(browser, 'owner')
  const page = await agency.newPage()
  await page.goto(`${app}/`)
  await settled(page)
  const dashboard = await text(page)
  check(
    dashboard.includes(`Choices ${number.format(team.records)} `) &&
      dashboard.includes(`Opt-in rate ${percent(team)} `),
    `the team dashboard shows ${number.format(team.records)} choices and ${percent(team)} opted in over 30 days`
  )
  const attention = await text(page.getByRole('region', { name: 'Needs attention' }))
  check(
    [
      ['Nordlicht Shop', '2 scan violations'],
      ['Praxis Sommer', 'Banner missing on 1 domain'],
      ['Alpenrad Magazin', 'Waiting for the client'],
      ['Nordlicht Blog', 'Changes are not live'],
      ['Nordlicht Blog', 'Last scan'],
      ['Sommer Kinderpraxis', 'Not published yet'],
    ].every(
      ([project, reason]) => attention.includes(project ?? '') && attention.includes(reason ?? '')
    ) && attention.indexOf('Nordlicht Shop') < attention.indexOf('Alpenrad Magazin'),
    'the projects that need someone are listed with their reasons, the most urgent first'
  )
  const tooFew = perProject.filter(
    (row) =>
      row.records > 0 &&
      row.records < 100 &&
      row.rejected / row.records > (outlier ? outlier.rejected / outlier.records : 0)
  )
  check(
    outlier !== undefined &&
      comparable.length >= 2 &&
      dashboard.includes(`Lowest: ${outlier.name},`) &&
      dashboard.includes(`Highest: ${outlier.name},`) &&
      tooFew.length > 0 &&
      tooFew.every((row) => !dashboard.includes(`Lowest: ${row.name},`)),
    `the rate tiles name ${outlier?.name}, the lowest opt-in rate among projects with 100 choices or more (${comparable.length} of ${perProject.length}; left out: ${perProject
      .filter((row) => row.records < 100)
      .map((row) => `${row.name} ${row.records}`)
      .join(', ')})`
  )
  const agencyIssues = await issues(page)
  check(
    (await text(page.getByRole('region', { name: 'Recently' }))).includes('Version 1 went live'),
    'the latest publishes and scans are listed'
  )

  const needs = page.getByRole('region', { name: 'Needs attention' })
  check(
    (await needs.locator('[data-issue] a.bg-accent').allTextContents())
      .map((label) => label.split(':')[0]?.trim())
      .every((label) => label === 'Review and publish'),
    'only "Review and publish" among the actions is in the accent'
  )
  await needs
    .locator('li', { hasText: '2 scan violations' })
    .getByRole('link', { name: 'Open the scan' })
    .click()
  await page.waitForURL(/\/projects\/[0-9a-z]{26}\/scans/i)
  check(true, 'a reason’s action leads to the place it is dealt with (the scans of the project)')

  await page.goto(`${app}/`)
  await settled(page)
  await page
    .getByRole('table', { name: 'Projects by choices in this period' })
    .getByRole('link', { name: 'Alpenrad Bikes' })
    .click()
  await page.waitForURL(new RegExp(`/projects/${bikesId}/consent`, 'i'))
  await settled(page)
  const project = await text(page)
  check(
    project.includes(`Choices ${number.format(bikes.records)} `) &&
      project.includes(`Opt-in rate ${percent(bikes)} `) &&
      project.includes('Choices per day'),
    `a project's statistics show its own ${number.format(bikes.records)} choices and a year as a calendar`
  )

  // The period is one choice for every page, and survives a reload.
  await page.getByRole('tab', { name: '7 days' }).click()
  await page.goto(`${app}/`)
  await settled(page)
  check(
    (await page.getByRole('tab', { name: '7 days' }).getAttribute('aria-selected')) === 'true',
    'the chosen period carries over to the dashboard'
  )

  // The chart is one tab stop and reads its values to the keyboard.
  const plot = page.getByRole('group', { name: /^Choices per step/ })
  await plot.focus()
  await page.keyboard.press('End')
  check(
    ((await page.locator('figure [aria-live]').first().textContent()) ?? '').includes(
      'Accepted all'
    ),
    'arrowing through the chart reads a step and its values'
  )
  await agency.close()

  // A client's person: their own client's projects and nothing else.
  const client = await signedIn(browser, 'client')
  const theirs = await client.newPage()
  await theirs.goto(`${app}/`)
  await settled(theirs)
  const own = await text(theirs)
  check(
    own.includes(`Choices ${number.format(demoClient.records)} `) &&
      own.includes('Alpenrad Magazin') &&
      own.includes('Waiting for your approval') &&
      !/Nordlicht|Praxis Sommer|Kinderpraxis/.test(own),
    `the client's dashboard shows their ${number.format(demoClient.records)} choices and no other client's project`
  )
  // Needs attention, as the client's person reads it: what waits for them and problems on their sites.
  const CLIENT_TYPES = ['violations', 'install', 'approval']
  const clientIssues = await issues(theirs)
  const expected = agencyIssues.filter(
    ([project, type]) => demoProjects.includes(project ?? '') && CLIENT_TYPES.includes(type ?? '')
  )
  const hidden = agencyIssues.filter(
    ([project, type]) => demoProjects.includes(project ?? '') && !CLIENT_TYPES.includes(type ?? '')
  )
  const ownAttention = await text(theirs.getByRole('region', { name: 'Needs attention' }))
  check(
    hidden.length > 0 &&
      JSON.stringify(clientIssues) === JSON.stringify(expected) &&
      !ownAttention.includes('Demo client') &&
      !/Never scanned|unchecked texts|Not published yet|Changes are not live|Last scan/.test(
        ownAttention
      ),
    `a client's person sees only what waits for them and problems on their sites (${expected
      .map((pair) => pair.join(': '))
      .join(', ')}; hidden: ${hidden.map((pair) => pair.join(': ')).join(', ')})`
  )
  await client.close()

  // Praxis Dr. Sommer's person: one project with real traffic and one with a dozen choices, nothing to compare.
  const sommer = await browser.newContext({
    viewport: { width: 1280, height: 900 },
    locale: 'en-GB',
    timezoneId: 'UTC',
  })
  const sommerPage = await sommer.newPage()
  await sommerPage.goto(`${app}/login`)
  await sommerPage.getByLabel('Email').fill('client-3@crumb.test')
  await sommerPage.getByLabel('Password').first().fill('password')
  await sommerPage.getByRole('button', { name: 'Sign in', exact: true }).click()
  await sommerPage.waitForURL(`${app}/`)
  await settled(sommerPage)
  const sommerText = await text(sommerPage)
  check(
    sommerText.includes('Too few choices to compare projects (under 100 each)') &&
      !sommerText.includes('Lowest:') &&
      !sommerText.includes('Highest:'),
    'with only one project at 100 choices, the rate tiles say there are too few to compare'
  )
  await sommer.close()

  if (shots) await screenshots(browser, bikesId)
} finally {
  await browser?.close()
  if (server.pid) process.kill(-server.pid)
  await rm(work, { recursive: true, force: true })
}

console.log(
  problems.length
    ? `\n✗ ${problems.length} problem(s)`
    : '\n✓ the dashboard shows what the database holds'
)
process.exit(problems.length ? 1 : 0)

/** The text of the page's main area, or of one part of it, with whitespace collapsed, so "Choices 1,204 " can be matched. */
async function text(scope: Page | Locator): Promise<string> {
  const content = await ('goto' in scope ? scope.locator('main') : scope).innerText()
  return `${content.replace(/\s+/g, ' ')} `
}

/** The reasons under "Needs attention", as [project, reason type] pairs in order. */
async function issues(page: Page): Promise<string[][]> {
  return page.evaluate(() =>
    [...document.querySelectorAll<HTMLElement>('[data-attention]')].flatMap((row) =>
      [...row.querySelectorAll<HTMLElement>('[data-issue]')].map((issue) => [
        row.dataset.attention ?? '',
        issue.dataset.issue ?? '',
      ])
    )
  )
}

/** Every panel has its data: no skeleton is left. */
async function settled(page: Page): Promise<void> {
  await page.locator('main').waitFor()
  await page.waitForFunction(() => document.querySelector('main [data-slot="skeleton"]') === null)
  await page.waitForTimeout(350)
}

async function signedIn(
  browser: Browser,
  role: string,
  colorScheme: 'light' | 'dark' = 'light',
  width = 1280
): Promise<BrowserContext> {
  const context = await browser.newContext({
    colorScheme,
    viewport: { width, height: 900 },
    locale: 'en-GB',
    timezoneId: 'UTC',
  })
  const page = await context.newPage()
  await page.goto(`${app}/dev/login/${role}`)
  await page.waitForURL(`${app}/`)
  await page.close()
  return context
}

async function screenshots(browser: Browser, projectId: string): Promise<void> {
  const out = join(root, 'evidence/ux/dashboard')
  await mkdir(out, { recursive: true })
  const views = [
    { name: 'team-dashboard', role: 'owner', path: '/' },
    { name: 'client-dashboard', role: 'client', path: '/' },
    { name: 'project-statistics', role: 'owner', path: `/projects/${projectId}/consent` },
  ]
  for (const scheme of ['light', 'dark'] as const) {
    for (const width of [360, 768, 1280]) {
      for (const view of views) {
        const context = await signedIn(browser, view.role, scheme, width)
        const page = await context.newPage()
        await page.goto(`${app}${view.path}`)
        await settled(page)
        // The window is made as tall as the page is long, whether the
        // document scrolls (phone) or the canvas inside the shell does.
        const height = await page.evaluate(() => {
          const inner = [...document.querySelectorAll('*')].map((element) =>
            getComputedStyle(element).overflowY === 'auto' && element.clientHeight > 400
              ? element.scrollHeight - element.clientHeight
              : 0
          )
          return Math.max(document.documentElement.scrollHeight, 900 + Math.max(0, ...inner))
        })
        await page.setViewportSize({ width, height })
        await page.waitForTimeout(200)
        await page.screenshot({
          path: join(out, `${view.name}-${width}-${scheme}.png`),
          fullPage: true,
        })
        await context.close()
      }
    }
  }
  // The other view of the chart: the opt-in rate against the period before, a step pointed at.
  for (const scheme of ['light', 'dark'] as const) {
    const context = await signedIn(browser, 'owner', scheme, 1280)
    const page = await context.newPage()
    await page.goto(`${app}/`)
    await settled(page)
    await page.getByRole('tab', { name: '90 days' }).click()
    await page.getByRole('tab', { name: 'Opt-in rate' }).click()
    await settled(page)
    await page
      .getByRole('group', { name: /^Opt-in rate per step/ })
      .hover({ position: { x: 380, y: 80 } })
    await page.screenshot({ path: join(out, `team-dashboard-opt-in-90-days-1280-${scheme}.png`) })
    await context.close()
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

async function freePort(): Promise<number> {
  const probe = Bun.listen({ hostname: '127.0.0.1', port: 0, socket: { data() {} } })
  const port = probe.port
  probe.stop(true)
  return port
}
