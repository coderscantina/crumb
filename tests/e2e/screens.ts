/**
 * Screenshots of the app outside the project workspace, for looking at.
 *
 *   bun run build && bun tests/e2e/screens.ts
 *
 * Boots the app in shared-host mode on SQLite with the dev seed, the demo
 * data (`DemoSeeder`) and tests/e2e/screens-seed.php, then shoots every page
 * of the team, the settings area, the shell's overlays, the sign-in pages
 * and a client's person's view at 360, 768 and 1280 px in light and dark
 * into evidence/ux/app/. It checks only that no page scrolls sideways,
 * nothing reaches past the canvas (the title row's actions included) and no
 * table cuts a column off inside its own box; tests/e2e/shell.ts and
 * onboarding.ts check behaviour, and onboarding.ts --screenshots adds the
 * first-run screens. The pictures still have to be looked at.
 */
import { spawn } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { mkdir, mkdtemp, rm } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join } from 'node:path'

import { type BrowserContext, chromium, type Page } from 'playwright'

const root = new URL('../../', import.meta.url).pathname
const out = join(root, 'evidence/ux/app')
const APP_PORT = await freePort()
const app = `http://127.0.0.1:${APP_PORT}`

const work = await mkdtemp(join(tmpdir(), 'crumb-screens-'))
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
  DEMO_RECORDS: '12000',
  PHP_CLI_SERVER_WORKERS: '1',
}

const problems: string[] = []

await mkdir(env.CRUMB_PUBLISH_ROOT)
await mkdir(out, { recursive: true })
await Bun.write(env.DB_DATABASE, '')
await run(['php', 'artisan', 'migrate:fresh', '--seed', '--force'])
await run(['php', 'artisan', 'db:seed', '--class=DemoSeeder', '--force'])
const clientId = await run(
  ['php', 'artisan', 'tinker', `--execute=require '${root}tests/e2e/screens-seed.php';`],
  true
)

const server = spawn(
  'php',
  [
    '-S',
    `127.0.0.1:${APP_PORT}`,
    '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
  ],
  { cwd: join(root, 'public'), env, stdio: 'ignore', detached: true }
)
const browser = await chromium.launch()

/** A view: where it is, and what to do there before the picture. */
type View = [name: string, path: string, prepare?: (page: Page) => Promise<unknown>]

const selector = (page: Page) =>
  page.getByRole('button', { name: /Switch team, client or project/ }).click()

const owner: View[] = [
  ['dashboard', '/'],
  ['projects', '/projects'],
  ['projects-attention', '/projects?status=attention&sort=-optIn'],
  ['projects-search', '/projects?q=nordlicht'],
  ['projects-none', '/projects?q=nothing-like-this'],
  [
    'projects-selected',
    '/projects',
    async (page) => {
      // Rows are ticked on a pointer device; a phone has no boxes.
      const box = page.getByRole('checkbox', { name: 'Select Alpenrad Bikes' })
      if (await box.isVisible()) await box.check()
    },
  ],
  ['clients', '/clients'],
  ['client-panel', `/clients?open=${clientId}`],
  ['consent', '/consent'],
  ['inbox', '/notifications'],
  ['settings-profile', '/settings/profile'],
  ['settings-security', '/settings/security'],
  ['settings-notifications', '/settings/notifications'],
  ['settings-data', '/settings/data'],
  ['settings-api', '/settings/api'],
  ['settings-team', '/settings/team'],
  ['settings-users', '/settings/users'],
  [
    'settings-invite',
    '/settings/users',
    (page) => page.getByRole('button', { name: 'Invite' }).click(),
  ],
  ['settings-webhooks', '/settings/webhooks'],
  ['settings-branding', '/settings/branding'],
  ['not-found', '/nothing-here'],
  ['access-denied', '/settings/scanners'],
  ['selector', '/projects', selector],
  [
    'selector-search',
    '/projects',
    async (page) => {
      await selector(page)
      await page.getByPlaceholder('Find a client or project…').fill('nord')
    },
  ],
  ['palette', '/projects', (page) => page.keyboard.press('ControlOrMeta+k')],
  ['shortcuts', '/projects', (page) => page.keyboard.press('?')],
]

const client: View[] = [
  ['client-dashboard', '/'],
  ['client-projects', '/projects'],
]

const guest: View[] = [
  ['login', '/login'],
  [
    'login-error',
    '/login',
    async (page) => {
      await page.getByLabel('Email').fill('nobody@crumb.test')
      await page.getByLabel('Password').first().fill('not-the-password')
      await page.getByRole('button', { name: 'Sign in' }).click()
      await page.getByRole('alert').first().waitFor()
    },
  ],
  ['forgot-password', '/forgot-password'],
]

try {
  await waitFor(`${app}/up`)

  for (const scheme of ['light', 'dark'] as const) {
    for (const width of [360, 768, 1280]) {
      for (const [role, views] of [
        ['owner', owner],
        ['client', client],
        [null, guest],
      ] as const) {
        const context = await browser.newContext({
          colorScheme: scheme,
          viewport: { width, height: width < 500 ? 780 : 900 },
          locale: 'en-GB',
        })
        if (role) await signIn(context, role)
        const page = await context.newPage()

        for (const [name, path, prepare] of views) {
          await page.goto(`${app}${path}`)
          await page.waitForLoadState('networkidle')
          await prepare?.(page)
          await page.waitForTimeout(450)
          await page.screenshot({ path: join(out, `${name}-${width}-${scheme}.png`) })

          const overflow = await page.evaluate(
            () => document.documentElement.scrollWidth - document.documentElement.clientWidth
          )
          if (overflow > 0)
            problems.push(`${name} at ${width} px scrolls sideways by ${overflow}px`)

          // The canvas clips or scrolls what reaches past it, so the document
          // can hold still while a title row action is cut off.
          const past = await page.evaluate(() => {
            const main = document.querySelector('main')
            if (!main) return 0
            const edge = main.getBoundingClientRect().right
            // Visually hidden text is a 1 px clip; inside a scroller or a clipping box, that box decides.
            const hidden = (element: Element) => {
              const style = getComputedStyle(element)
              return style.clipPath !== 'none' || style.clip !== 'auto'
            }
            let most = 0
            for (const element of main.querySelectorAll('*')) {
              const box = element.getBoundingClientRect()
              if (box.width === 0 || box.height === 0 || hidden(element)) continue
              let parent = element.parentElement
              let contained = false
              while (parent && parent !== main) {
                if (hidden(parent) || getComputedStyle(parent).overflowX !== 'visible')
                  contained = true
                parent = parent.parentElement
              }
              if (!contained) most = Math.max(most, Math.round(box.right - edge))
            }
            return most
          })
          if (past > 0) problems.push(`${name} at ${width} px reaches ${past}px past the canvas`)

          // A table scrolls inside its own box, so the page can hold still
          // while a column is cut off. None of these lists should.
          const clipped = await page.evaluate(() =>
            [...document.querySelectorAll('main [role="table"]')]
              .map((table) => table.parentElement)
              .filter((box): box is HTMLElement => box !== null)
              .map((box) => box.scrollWidth - box.clientWidth)
              .filter((cut) => cut > 0)
          )
          for (const cut of clipped) {
            problems.push(`${name} at ${width} px cuts ${cut}px off a table`)
          }
        }
        await context.close()
      }
    }
  }
} finally {
  await browser.close()
  if (server.pid) process.kill(-server.pid)
  await rm(work, { recursive: true, force: true })
}

for (const problem of problems) console.log(`✗ ${problem}`)
console.log(problems.length ? `\n✗ ${problems.length} problem(s)` : `\n✓ screenshots in ${out}`)
process.exit(problems.length ? 1 : 0)

async function signIn(context: BrowserContext, role: string): Promise<void> {
  const page = await context.newPage()
  await page.goto(`${app}/dev/login/${role}`)
  await page.waitForURL(`${app}/`)
  await page.close()
}

/** Runs a command; with `capture`, answers the last line it printed. */
async function run(command: string[], capture = false): Promise<string> {
  const child = spawn(command[0] ?? '', command.slice(1), {
    cwd: root,
    env,
    stdio: ['ignore', capture ? 'pipe' : 'inherit', 'inherit'],
  })
  let output = ''
  child.stdout?.on('data', (chunk: Buffer) => (output += chunk.toString()))
  const code = await new Promise<number | null>((resolve) => child.on('exit', resolve))
  if (code !== 0) throw new Error(`${command.join(' ')} exited with ${code}`)
  return output.trim().split('\n').at(-1) ?? ''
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
