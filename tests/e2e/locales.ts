/**
 * End to end: every shipped locale on a fixture site with the real runtime,
 * and the translation editor.
 *
 *   bun run build && bun tests/e2e/locales.ts
 *
 * Boots the app in shared-host mode on SQLite with the dev seed, makes the
 * seeded owner root, and publishes one project with all 27 locales, GA4,
 * the ads tag and YouTube through the real publish pipeline. The fixture
 * blog then loads it in Chromium at 360 px once per locale (the page's
 * `lang` set to the locale): the first layer, the settings layer and the
 * YouTube click-to-load placeholder are shot into evidence/m08/ and checked
 * for overflow. A responsive `iframe { max-width: 100% }` is added to the
 * blog, which embeds a fixed 560 px frame. Last, the translation editor is
 * shot at 360 and 1280 px in light and dark.
 *
 * With `--tcf`, the project turns TCF on instead, with the six vendors of
 * the fixture Global Vendor List (packages/fixtures/tcf, synced through the
 * real `tcf:sync` from the site server). For every locale the TCF first
 * layer, the settings layer and the settings layer with the first purpose
 * and the first vendor opened are shot into evidence/release/tcf-locales/
 * and checked for overflow; no editor shots. The fixture has IAB's German
 * purpose texts only, so the other locales show the GVL's English there.
 *
 * Overflow is reported, not fixed here: the runtime is packages/runtime's.
 */
import { type ChildProcess, spawn } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { mkdir, mkdtemp, readdir, rm } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join, normalize } from 'node:path'

import { type Browser, chromium, type Locator, type Page } from 'playwright'

import { paths } from '../../packages/fixtures/src/paths.ts'
import { schemaErrors } from '../../packages/fixtures/src/schema.ts'

const root = new URL('../../', import.meta.url).pathname
const tcf = process.argv.includes('--tcf')
const out = join(root, tcf ? 'evidence/release/tcf-locales' : 'evidence/m08')
const APP_PORT = 8797
const SITE_PORT = 8798
const WIDTH = 360
const app = `http://127.0.0.1:${APP_PORT}`
const crumbHost = `http://crumb.localhost:${SITE_PORT}`
const blog = `http://blog.localhost:${SITE_PORT}/`

const LOCALES = [
  'bg',
  'cs',
  'da',
  'de',
  'el',
  'en',
  'es',
  'et',
  'fi',
  'fr',
  'ga',
  'hr',
  'hu',
  'it',
  'lt',
  'lv',
  'mt',
  'nl',
  'no',
  'pl',
  'pt',
  'ro',
  'sk',
  'sl',
  'sv',
  'tr',
  'uk',
]

const work = await mkdtemp(join(tmpdir(), 'crumb-e2e-locales-'))
const publishRoot = join(work, 'published')
await mkdir(publishRoot)
await mkdir(out, { recursive: true })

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
  // The editor is shot as a maintainer sees it; the script never saves.
  CRUMB_LOCALES_EDITABLE: 'true',
  PHP_CLI_SERVER_WORKERS: '1',
  ...(tcf
    ? { CRUMB_TCF_CMP_ID: '4095', CRUMB_TCF_GVL_URL: `http://127.0.0.1:${SITE_PORT}/gvl` }
    : {}),
}

const problems: string[] = []
const findings: string[] = []
const check = (ok: boolean, what: string) => {
  console.log(`${ok ? '✓' : '✗'} ${what}`)
  if (!ok) problems.push(what)
}

// The site first: if its port is taken, nothing is left running. It also serves the GVL to tcf:sync.
let key = ''
const site = serveSite()
await Bun.write(env.DB_DATABASE, '')
await run(['php', 'artisan', 'migrate:fresh', '--seed', '--force'])
if (tcf) await run(['php', 'artisan', 'tcf:sync'])
key =
  (await run(['php', 'artisan', 'tinker', `--execute=${setup()}`])).trim().split('\n').pop() ?? ''
check(
  /^[a-z0-9]{12}$/.test(key),
  `published one ${tcf ? 'TCF ' : ''}project with every locale (${key})`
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
let browser: Browser | undefined

try {
  await validatePublished()
  await waitFor(`${app}/up`)
  browser = await chromium.launch()

  for (const locale of LOCALES) await (tcf ? tcfIn : bannerIn)(browser, locale)
  if (!tcf) await editorShots(browser)
} finally {
  await browser?.close()
  site.stop(true)
  if (server.pid) process.kill(-server.pid)
  await rm(work, { recursive: true, force: true })
}

for (const finding of findings) console.log(`! ${finding}`)
console.log(
  problems.length
    ? `\n✗ ${problems.length} problem(s)`
    : `\n✓ the ${tcf ? 'TCF ' : ''}banner renders in all ${LOCALES.length} locales at ${WIDTH} px without overflow`
)
process.exit(problems.length ? 1 : 0)

/** The project, made and published as the seeded owner, who becomes root for the editor. */
function setup(): string {
  return `
    $team = App\\Models\\Team::query()->where('name', Database\\Seeders\\DevSeeder::TEAM)->firstOrFail();
    $owner = App\\Models\\User::query()->where('email', Database\\Seeders\\DevSeeder::email('owner'))->firstOrFail();
    $owner->forceFill(['is_root' => true])->save();
    echo app(App\\Support\\CurrentTeam::class)->run($team, function () use ($owner) {
      $client = App\\Models\\Client::query()->create(['name' => 'Locale check', 'rights' => App\\Enums\\ClientRights::Edit]);
      $project = App\\Models\\Project::query()->create([
        'client_id' => $client->id, 'name' => 'Locale check', 'domains' => ['blog.localhost'],
        'default_locale' => 'en', 'locales' => app(App\\Support\\LocaleSources::class)->locales(),
        'privacy_policy_url' => '${crumbHost}/privacy', 'imprint_url' => '${crumbHost}/imprint',
      ]);
      $catalog = app(App\\Support\\ServiceCatalog::class)->all();
      foreach ([['ga4', 'google-analytics', 'tags.localhost'], ['ads', 'google-ads', 'ads.localhost'], ['youtube', 'youtube', 'video.localhost']] as [$key, $from, $host]) {
        $entry = $catalog[$from];
        App\\Models\\Service::query()->create([
          'project_id' => $project->id, 'category_id' => $project->categories()->where('key', $entry['category'])->value('id'),
          'key' => $key, 'catalog_key' => $from, 'name' => $entry['name'], 'vendor' => $entry['vendor'], 'description' => '',
          'privacy_policy_url' => $entry['privacyPolicyUrl'], 'hosts' => [$host], 'cookies' => $entry['cookies'],
          'storage' => $entry['storage'], 'consent_mode' => $entry['consentMode'],
        ]);
      }
      if (${tcf}) {
        // TCF publishes only as a modal with the settings button (0023).
        $project->update(['theme' => ['layout' => 'modal', 'position' => 'center', 'tokens' => [], 'css' => '', 'settingsButton' => 'bottom-left']]);
        App\\Models\\TcfSetting::query()->create([
          'project_id' => $project->id, 'enabled' => true, 'publisher_country_code' => 'AT',
          'vendors' => array_map(intval(...), array_keys(App\\Models\\TcfVendorList::latest()->activeVendors())),
        ]);
      }
      app(App\\Actions\\Publishing\\Publish::class)->request($project->fresh(), $owner);
      return PHP_EOL.$project->key;
    });
  `
}

async function bannerIn(browser: Browser, locale: string): Promise<void> {
  const texts = (await Bun.file(join(root, `locales/${locale}.json`)).json()) as {
    banner: Record<string, string>
  }
  const context = await browser.newContext({ viewport: { width: WIDTH, height: 780 }, locale })
  const page = await context.newPage()
  await page.goto(`${blog}?lang=${locale}`)
  await page.addStyleTag({ content: 'iframe { max-width: 100%; }' })
  const first = page.locator('[data-crumb-banner] .layer').first()
  await first.waitFor()
  await page.waitForTimeout(300)

  const title = await first.locator('.title').textContent()
  check(title === texts.banner.title, `${locale}: the banner shows the ${locale} title`)
  await page.screenshot({ path: join(out, `banner-${locale}-${WIDTH}.png`) })
  await overflow(page, locale, 'first layer')
  await buttonSizes(first, locale, 'first layer', texts.banner)

  await first.getByRole('button', { name: texts.banner.settings, exact: true }).click()
  const settings = page.locator('[data-crumb-banner] dialog.settings')
  await settings.waitFor()
  await page.waitForTimeout(300)
  await page.screenshot({ path: join(out, `settings-${locale}-${WIDTH}.png`) })
  await overflow(page, locale, 'settings layer')
  await buttonSizes(settings, locale, 'settings layer', texts.banner)

  await settings.getByRole('button', { name: texts.banner.rejectAll, exact: true }).click()
  const frame = page.locator('iframe[data-crumb="youtube"]')
  await frame.scrollIntoViewIfNeeded()
  await page.waitForTimeout(300)
  await frame.screenshot({ path: join(out, `placeholder-${locale}-${WIDTH}.png`) })
  const placeholder = await frame.evaluate((element: HTMLIFrameElement) => {
    const body = element.contentDocument?.body
    return body
      ? { scroll: body.scrollWidth, client: body.clientWidth, text: body.textContent ?? '' }
      : null
  })
  check(
    placeholder !== null &&
      placeholder.scroll <= placeholder.client + 1 &&
      placeholder.text.includes('YouTube'),
    `${locale}: the placeholder names YouTube and fits its frame`
  )
  await context.close()
}

/**
 * The TCF first layer, then the settings layer as its vendor link opens it,
 * then with the first purpose and the first vendor opened: each shot and
 * checked for overflow, and the locale's own labels on screen.
 */
async function tcfIn(browser: Browser, locale: string): Promise<void> {
  const texts = (await Bun.file(join(root, `locales/${locale}.json`)).json()) as {
    banner: Record<string, string>
  }
  const { labels } = (await Bun.file(join(root, `locales/tcf/${locale}.json`)).json()) as {
    labels: Record<string, string>
  }
  const context = await browser.newContext({ viewport: { width: WIDTH, height: 780 }, locale })
  const page = await context.newPage()
  await page.goto(`${blog}?lang=${locale}`)
  const first = page.locator('[data-crumb-banner] .layer').first()
  await first.locator('.tcf').waitFor()
  await page.waitForTimeout(300)

  const vendors = await first.locator('.tcf .link').textContent()
  const intro = await first.locator('.tcf .text').first().textContent()
  check(
    vendors?.startsWith(labels.vendors ?? '') === true &&
      intro === labels.intro?.replace('{vendors}', vendors.replace(/\D/g, '')),
    `${locale}: the TCF first layer shows the ${locale} intro and vendor link`
  )
  await page.screenshot({ path: join(out, `tcf-first-${locale}-${WIDTH}.png`) })
  await overflow(page, locale, 'TCF first layer')
  await buttonSizes(first, locale, 'TCF first layer', texts.banner)

  await first.locator('.tcf .link').click()
  const settings = page.locator('[data-crumb-banner] dialog.settings')
  await settings.waitFor()
  await page.waitForTimeout(300)
  const headings = await settings.locator('.tcf h3').allTextContents()
  check(
    headings.includes(labels.purposes ?? '') && headings.includes(labels.vendors ?? ''),
    `${locale}: the TCF settings layer shows the ${locale} headings`
  )
  await page.screenshot({ path: join(out, `tcf-vendors-${locale}-${WIDTH}.png`) })
  await overflow(page, locale, 'TCF settings layer')

  for (const [name, selector] of [
    ['purpose', '.tcf details'],
    ['vendor', '#crumb-tcf-vendors + ul details'],
  ] as const) {
    const details = settings.locator(selector).first()
    await details.evaluate((element) => ((element as HTMLDetailsElement).open = true))
    await details.scrollIntoViewIfNeeded()
    await page.waitForTimeout(200)
    await page.screenshot({ path: join(out, `tcf-${name}-${locale}-${WIDTH}.png`) })
    await overflow(page, locale, `TCF settings layer with a ${name} open`)
  }
  await buttonSizes(settings, locale, 'TCF settings layer', texts.banner)
  await context.close()
}

/** Every box of the banner stays inside the viewport and no text runs out of its box. */
async function overflow(page: Page, locale: string, layer: string): Promise<void> {
  const issues = await page.evaluate((width) => {
    const host = document.querySelector('[data-crumb-banner]')
    const found: string[] = []
    for (const element of host?.shadowRoot?.querySelectorAll<HTMLElement>('*') ?? []) {
      if (element.closest('dialog:not([open])')) continue
      const box = element.getBoundingClientRect()
      if (box.width === 0 || box.height === 0) continue
      const name = `${element.tagName.toLowerCase()}${element.className ? `.${String(element.className).split(' ').join('.')}` : ''} "${(element.textContent ?? '').trim().slice(0, 40)}"`
      if (box.left < -0.5 || box.right > width + 0.5)
        found.push(`${name} reaches ${Math.round(box.left)} to ${Math.round(box.right)} px`)
      // Text that runs out of its own box. Containers are left out: the
      // settings head lets its close button bleed into the padding on purpose.
      const leaf = element.children.length === 0
      if (leaf && element.scrollWidth > element.clientWidth + 1 && element.clientWidth > 0)
        found.push(`${name} is ${element.scrollWidth} px wide in a ${element.clientWidth} px box`)
    }
    return found
  }, WIDTH)
  check(
    issues.length === 0,
    `${locale}: no overflow in the ${layer}${issues.length ? `: ${issues.join('; ')}` : ''}`
  )
}

/** Reject and accept get the same size (docs/design.md); a difference is a finding for the runtime. */
async function buttonSizes(
  layer: Locator,
  locale: string,
  name: string,
  banner: Record<string, string>
): Promise<void> {
  const size = async (label: string) =>
    (await layer.getByRole('button', { name: label, exact: true }).boundingBox()) ?? {
      width: 0,
      height: 0,
    }
  const reject = await size(banner.rejectAll ?? '')
  const accept = await size(banner.acceptAll ?? '')
  if (Math.abs(reject.width - accept.width) > 1 || Math.abs(reject.height - accept.height) > 1) {
    findings.push(
      `${locale} ${name}: "${banner.rejectAll}" ${Math.round(reject.width)}×${Math.round(reject.height)} px, "${banner.acceptAll}" ${Math.round(accept.width)}×${Math.round(accept.height)} px`
    )
  }
}

async function editorShots(browser: Browser): Promise<void> {
  for (const colorScheme of ['light', 'dark'] as const) {
    for (const width of [360, 1280]) {
      const context = await browser.newContext({
        colorScheme,
        viewport: { width, height: 1000 },
        locale: 'en-GB',
      })
      const page = await context.newPage()
      await page.goto(`${app}/dev/login/owner`)
      await page.waitForURL(`${app}/`)
      for (const [name, url] of [
        ['translations', `${app}/settings/translations`],
        ['translation-hu', `${app}/settings/translations/hu`],
      ] as const) {
        await page.goto(url)
        await page.waitForLoadState('networkidle')
        await page.waitForTimeout(400)
        if (name === 'translation-hu') {
          // A person's edit: the text is ticked and the save button counts it.
          await page.getByLabel('Title', { exact: true }).fill('Adatvédelmi beállítások ')
        }
        await page.screenshot({
          path: join(out, `${name}-${width}-${colorScheme}.png`),
          fullPage: name === 'translations',
        })
      }
      await context.close()
    }
  }
  console.log(`✓ editor screenshots in ${out}`)
}

async function validatePublished(): Promise<void> {
  const files = (await readdir(publishRoot, { recursive: true }))
    .map(String)
    .filter((file) => file.endsWith('.json'))
  for (const file of files) {
    const errors = schemaErrors('LocaleFile', await Bun.file(join(publishRoot, file)).json())
    if (errors.length) problems.push(`${file}: ${errors.join('; ')}`)
  }
  check(
    files.length === LOCALES.length,
    `${files.length} published locale files validate against the schema`
  )
}

function serveSite() {
  const types: Record<string, string> = {
    js: 'text/javascript; charset=utf-8',
    json: 'application/json; charset=utf-8',
  }
  const withPorts = (body: string) =>
    body.replace(/(\/\/[a-z0-9-]+\.localhost)\//g, `$1:${SITE_PORT}/`)

  return Bun.serve({
    hostname: '127.0.0.1',
    port: SITE_PORT,
    async fetch(request) {
      const url = new URL(request.url)
      if (url.pathname.startsWith('/gvl/')) {
        // tcf:sync's IAB: the fixture list and IAB's German purposes, 404 for every other language.
        const file = Bun.file(join(paths.fixtures, 'tcf', url.pathname.slice(5)))
        return (await file.exists()) && url.pathname.slice(5) !== 'vectors.json'
          ? new Response(file, { headers: { 'content-type': 'application/json' } })
          : new Response('not found', { status: 404 })
      }
      if (url.hostname === 'crumb.localhost') {
        if (request.method === 'POST')
          return new Response(null, {
            status: 204,
            headers: { 'access-control-allow-origin': '*' },
          })
        const file = Bun.file(join(publishRoot, normalize(url.pathname).replace(/^\/+/, '')))
        if (!(await file.exists())) return new Response('not found', { status: 404 })
        const headers = new Headers({
          'content-type': types[url.pathname.split('.').pop() ?? ''] ?? 'text/plain',
        })
        if (url.pathname.endsWith('.json')) headers.set('access-control-allow-origin', '*')
        return new Response(file, { headers })
      }

      const dir =
        url.hostname === 'blog.localhost'
          ? join(paths.fixtures, 'sites/blog')
          : join(paths.fixtures, 'vendors', url.hostname)
      const relative = normalize(url.pathname).replace(/^\/+/, '')
      for (const candidate of [relative, `${relative}.html`, join(relative, 'index.html')]) {
        const file = Bun.file(join(dir, candidate))
        if (!candidate.includes('_headers') && (await file.exists()) && file.size > 0) {
          const lang = url.searchParams.get('lang') ?? 'en'
          const body = withPorts((await file.text()).replaceAll('{{project}}', key)).replace(
            '<html lang="en">',
            `<html lang="${lang}">`
          )
          return new Response(body, { headers: { 'content-type': file.type } })
        }
      }
      return new Response('not found', { status: 404 })
    },
  })
}

async function run(command: string[]): Promise<string> {
  const child: ChildProcess = spawn(command[0] ?? '', command.slice(1), {
    cwd: root,
    env,
    stdio: ['ignore', 'pipe', 'inherit'],
  })
  let output = ''
  child.stdout?.on('data', (chunk: Buffer) => (output += chunk.toString()))
  const code = await new Promise<number | null>((resolve) => child.on('exit', resolve))
  if (code !== 0)
    throw new Error(`${command.join(' ')} exited with ${code}\n${output.slice(-2000)}`)
  return output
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
