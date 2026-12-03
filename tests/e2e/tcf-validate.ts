/**
 * End to end: the IAB TCF validation of a published crumb banner, one line per
 * check of IAB's controls catalogue for TCF Policies 5.0.b (November 2026)
 * with the requirement of docs/tcf.md it proves.
 *
 *   bun run build && bun tests/e2e/tcf-validate.ts [--validator]
 *
 * Boots the app in shared-host mode on SQLite with the dev seed and a fake IAB
 * that serves the fixture Global Vendor List, IAB's CMP list and Google's ad
 * tech providers (packages/fixtures/tcf, tests/Fixtures/tcf). `tcf:sync`
 * stores them; the admin's own mutations set up and publish two TCF projects,
 * approved by the client's person:
 *
 * - "TCF blog" on blog-tcf.localhost: vendors 8, 21 and Google (755),
 *   publisher restrictions on purposes 2 and 7, ad tech providers 70, 89 and
 *   108, Google Ad Manager left to TCF (limited ads), GA4 by category.
 * - "TCF group" on news.shared.localhost and tv.shared.localhost: consent
 *   shared across shared.localhost (group scope).
 *
 * Chromium then visits the fixture blog and checks every technical and UI
 * check of the catalogue that a machine can decide: the `__tcfapi` answers,
 * every TC string decoded with iabtcf-es and every AC string with the
 * runtime's decoder, the layers' disclosures, the records, re-consent with a
 * controlled clock, and the GVL version rule across three new lists from IAB.
 * Nothing may write consent without a click. Checks that need a person or IAB
 * print `–` with the reason and do not fail the run.
 *
 * --validator also runs IAB's CMP Validator (the Chrome Web Store extension
 * ffhhjklgcfabkpholngojpkijlafjooc, downloaded from the store's public CRX
 * endpoint and loaded unpacked) against a second install synced from IAB's
 * real lists, prints its automatic checks and writes them to
 * evidence/tcf-certification/validator.json. Extensions need Playwright's full
 * Chromium (`bunx playwright install chromium`) or a Chromium given in
 * CRUMB_VALIDATOR_BROWSER; the run reaches IAB and Google.
 */
import { Database } from 'bun:sqlite'
import { type ChildProcess, spawn } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { mkdir, mkdtemp, readdir, rm } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join, normalize } from 'node:path'

import { type Browser, type BrowserContext, chromium, type Locator, type Page } from 'playwright'

import { paths } from '../../packages/fixtures/src/paths.ts'
import { schemaErrors } from '../../packages/fixtures/src/schema.ts'
import { TCString } from '../../packages/runtime/node_modules/@iabtechlabtcf/core'
import type { Config, LocaleFile, TcfVendor } from '../../packages/runtime/src/contract.ts'
import { consentedAc } from '../../packages/runtime/src/tcf/ac.ts'
import type { PingReturn, TcData } from '../../packages/runtime/src/tcf/api.ts'

const root = new URL('../../', import.meta.url).pathname
const runValidator = process.argv.includes('--validator')
const CMP_ID = 4095
const DAY = 86_400_000
/** The re-asks the harness publishes, so the clock tests have their own numbers. */
const REASK_ACCEPT = 200
const REASK_REJECT = 180
const VENDORS = [8, 21, 755]
const ATPS = [70, 89, 108]
const RESTRICTED = [2, 7]

const SITE_PORT = await freePort()
const site = (host: string, path = '/') => `http://${host}:${SITE_PORT}${path}`
const iabBase = `http://127.0.0.1:${SITE_PORT}/iab`

type Result = 'pass' | 'fail' | 'manual'
const results: { id: string; result: Result; what: string }[] = []
/** One catalogue check or requirement, printed with its number. */
function check(id: string, ok: boolean, what: string): void {
  console.log(`${ok ? '✓' : '✗'} ${id}: ${what}`)
  results.push({ id, result: ok ? 'pass' : 'fail', what })
}
/** A check a machine cannot decide here, with the reason. */
function manual(id: string, why: string): void {
  console.log(`– ${id}: ${why}`)
  results.push({ id, result: 'manual', what: why })
}

/** The fake IAB: the GVL version it serves and the vendors it marks deleted. */
const iab = { version: 172, deleted: [] as number[], gvlRequests: 0 }
/** The parts of a Global Vendor List the harness reads. */
interface Gvl {
  vendors: Record<string, { purposes: number[]; flexiblePurposes: number[] }>
  purposes: Record<string, { name: string; illustrations: string[] }>
}
const fixtureGvl: Gvl = await Bun.file(join(paths.fixtures, 'tcf/vendor-list.json')).json()
/** Which project file each fixture host embeds, and the published directory it is served from. */
const hosts = new Map<string, { publishRoot: string; key: string }>()
const crumbRoots = new Map<string, string>()
const server = serveSite()

const work = await mkdtemp(join(tmpdir(), 'crumb-tcf-'))
const installs: Install[] = []
let browser: Browser | undefined

// ---------------------------------------------------------------------------
// The install

interface Install {
  name: string
  url: string
  env: Record<string, string>
  publishRoot: string
  stop(): void
}

/** One install of the app in shared mode on SQLite with the dev seed, served by PHP's built-in server. */
async function boot(name: string, tcf: Record<string, string>): Promise<Install> {
  const port = await freePort()
  const url = `http://127.0.0.1:${port}`
  const dir = join(work, name)
  const publishRoot = join(dir, 'published')
  await mkdir(publishRoot, { recursive: true })
  const crumbHost = name === 'main' ? 'crumb.localhost' : `crumb-${name}.localhost`
  crumbRoots.set(crumbHost, publishRoot)
  const env: Record<string, string> = {
    ...(process.env as Record<string, string>),
    APP_ENV: 'local',
    APP_DEBUG: 'true',
    APP_KEY: `base64:${randomBytes(32).toString('base64')}`,
    APP_URL: url,
    CRUMB_MODE: 'shared',
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: join(dir, 'db.sqlite'),
    MAIL_MAILER: 'array',
    CRUMB_PUBLISH_ROOT: publishRoot,
    CRUMB_PUBLISH_URL: site(crumbHost, ''),
    CRUMB_CONSENT_ENDPOINT: `${url}/api/consent`,
    CRUMB_TCF_CMP_ID: String(CMP_ID),
    CRUMB_TCF_CMP_VERSION: '1',
    // One worker: SQLite without a busy timeout fails a write that meets another.
    PHP_CLI_SERVER_WORKERS: '1',
    ...tcf,
  }
  await Bun.write(env.DB_DATABASE ?? '', '')
  await run(env, ['php', 'artisan', 'migrate:fresh', '--seed', '--force'])
  const php = spawn(
    'php',
    [
      '-S',
      `127.0.0.1:${port}`,
      '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
    ],
    { cwd: join(root, 'public'), env, stdio: 'ignore', detached: true }
  )
  const install: Install = {
    name,
    url,
    env,
    publishRoot,
    stop: () => {
      if (php.pid) process.kill(-php.pid)
    },
  }
  installs.push(install)
  await waitFor(`${url}/up`)
  return install
}

/** `tcf:sync` stores the three lists, and asks IAB again only once the cached copy expired (A14). */
async function syncLists(install: Install): Promise<void> {
  const output = await artisan(install, ['tcf:sync'])
  check(
    'CC tech 5 (A16)',
    /Stored the CMP list with \d+ CMPs/.test(output) &&
      /Stored Global Vendor List version 172/.test(output),
    "tcf:sync stores IAB's CMP list, Google's ad tech providers and GVL 172 on the server"
  )
  const before = iab.gvlRequests
  const again = await artisan(install, ['tcf:sync'])
  check(
    'A14',
    iab.gvlRequests === before && again.includes('still fresh'),
    'a second tcf:sync within the max-age asks IAB for nothing'
  )
  const cmps: { cmps: Record<string, unknown> } = await Bun.file(
    join(root, 'tests/Fixtures/tcf/cmp-list.json')
  ).json()
  manual(
    'CC tech 5 (A16, G1)',
    `the TC strings carry crumb's test CMP ID ${CMP_ID}, which IAB's CMP list (${Object.keys(cmps.cmps).length} CMPs in the fixture) does not hold and a publish accepts only with APP_ENV local or testing (tests/Feature/Tcf/CmpListTest.php); a registered ID comes with the operator's IAB registration`
  )
}

// ---------------------------------------------------------------------------
// Setting up and publishing, through the mutations the admin calls

interface Project {
  id: string
  key: string
  version: number
}

async function setUpBlog(install: Install, owner: BrowserContext): Promise<Project> {
  const page = await adminPage(owner, install)
  const clientId = await demoClient(page)
  let project = await mutate<Project>(page, 'projects.create', {
    clientId,
    name: 'TCF blog',
    domains: ['blog-tcf.localhost'],
    defaultLocale: 'en',
  })
  project = await mutate<Project>(page, 'projects.update', {
    id: project.id,
    version: project.version,
    name: 'TCF blog',
    domains: ['blog-tcf.localhost'],
    defaultLocale: 'en',
    locales: ['en', 'de'],
    privacyPolicyUrl: site('blog-tcf.localhost', '/post'),
  })
  project = await tcfLook(page, project)
  project = await mutate<Project>(page, 'projects.updatePolicy', {
    id: project.id,
    version: project.version,
    policyDefault: 'opt-in',
    policyRegions: [],
    reaskAfterRejectDays: REASK_REJECT,
    reaskAfterAcceptDays: REASK_ACCEPT,
  })
  const categories = await categoryIds(page, project.id)
  await addService(page, project.id, categories, 'google-analytics', 'ga4', 'tags.localhost')
  // Google Ads conversion tracking lists the ad signals of Consent Mode, which TCF then grants or denies (F2).
  await addService(page, project.id, categories, 'google-ads', 'gads', 'googleads.localhost')
  const ads = await addService(
    page,
    project.id,
    categories,
    'google-ad-manager',
    'ads',
    'ads.localhost'
  )
  await mutate(page, 'tcfSettings.update', {
    projectId: project.id,
    version: 0,
    enabled: true,
    vendors: VENDORS,
    publisherCountryCode: 'AT',
    services: [{ id: ads.id, tcfVendor: 755 }],
    atps: ATPS,
    requireConsentPurposes: RESTRICTED,
  })
  // Limited ads: Google Ad Manager runs after any choice and reads its signals from __tcfapi (0023).
  const { services } = await query<{ services: Service[] }>(page, 'projects.services', {
    projectId: project.id,
  })
  const linked = services.find((service) => service.id === ads.id) ?? ads
  await mutate(page, 'services.update', { ...serviceArgs(linked), load: 'tcf' })
  await page.close()
  return project
}

async function setUpGroup(install: Install, owner: BrowserContext): Promise<Project> {
  const page = await adminPage(owner, install)
  const clientId = await demoClient(page)
  const domains = ['news.shared.localhost', 'tv.shared.localhost']
  let project = await mutate<Project>(page, 'projects.create', {
    clientId,
    name: 'TCF group',
    domains,
    defaultLocale: 'en',
  })
  project = await mutate<Project>(page, 'projects.update', {
    id: project.id,
    version: project.version,
    name: 'TCF group',
    domains,
    defaultLocale: 'en',
    locales: ['en'],
    privacyPolicyUrl: site('news.shared.localhost', '/post'),
    cookieDomain: 'shared.localhost',
    groupUrl: site('news.shared.localhost', '/post'),
  })
  project = await tcfLook(page, project)
  // No publisher restrictions here, so Google's purpose 7 may rest on legitimate interest (F2).
  const categories = await categoryIds(page, project.id)
  await addService(page, project.id, categories, 'google-ads', 'gads', 'googleads.localhost')
  await mutate(page, 'tcfSettings.update', {
    projectId: project.id,
    version: 0,
    enabled: true,
    vendors: [21, 755],
    publisherCountryCode: 'AT',
    services: [],
  })
  await page.close()
  return project
}

/** The look TCF asks for: a modal and the settings button (0023). */
const tcfLook = (page: Page, project: Project) =>
  mutate<Project>(page, 'projects.updateTheme', {
    id: project.id,
    version: project.version,
    layout: 'modal',
    position: 'center',
    tokens: null,
    css: '',
    settingsButton: 'bottom-left',
  })

/** Published by the agency and approved by the client's person, since the dev seed's client approves before publish. */
async function publish(
  install: Install,
  owner: BrowserContext,
  client: BrowserContext,
  projectId: string,
  version: number
): Promise<void> {
  const agency = await adminPage(owner, install)
  const request = await mutate<{ id: string; status: string }>(agency, 'projects.publish', {
    id: projectId,
  })
  await agency.close()
  const person = await adminPage(client, install)
  const approved = await mutate<{ status: string; configVersion: number }>(
    person,
    'projects.approve',
    { id: request.id }
  )
  await person.close()
  if (
    request.status !== 'pending' ||
    approved.status !== 'published' ||
    approved.configVersion !== version
  ) {
    throw new Error(
      `publishing ${projectId}: ${request.status}, then ${approved.status} ${approved.configVersion}`
    )
  }
}

interface Service {
  id: string
  version: number
  categoryId: string
  name: string
  vendor: string
  description: string
  privacyPolicyUrl: string
  hosts: string[]
  cookies: unknown[]
  storage: unknown[]
  consentMode: string[]
}

const serviceArgs = ({
  id,
  version,
  categoryId,
  name,
  vendor,
  description,
  privacyPolicyUrl,
  hosts,
  cookies,
  storage,
  consentMode,
}: Service) => ({
  id,
  version,
  categoryId,
  name,
  vendor,
  description,
  privacyPolicyUrl,
  hosts,
  cookies,
  storage,
  consentMode,
})

/** A service from the catalogue, on the fake vendor host the fixture blog loads. */
async function addService(
  page: Page,
  projectId: string,
  categories: Record<string, string>,
  catalogKey: string,
  key: string,
  host: string
): Promise<Service> {
  const catalogue: {
    services: {
      key: string
      name: string
      vendor: string
      category: string
      privacyPolicyUrl: string
      cookies: unknown[]
      storage: unknown[]
      consentMode: string[]
    }[]
  } = await Bun.file(join(root, 'resources/catalog/services.json')).json()
  const entry = catalogue.services.find((service) => service.key === catalogKey)
  if (!entry) throw new Error(`no catalogue entry ${catalogKey}`)
  return mutate<Service>(page, 'services.create', {
    projectId,
    categoryId: categories[entry.category],
    key,
    catalogKey,
    name: entry.name,
    vendor: entry.vendor,
    description: `${entry.name} on the fixture site`,
    privacyPolicyUrl: entry.privacyPolicyUrl,
    hosts: [host],
    cookies: entry.cookies,
    storage: entry.storage,
    consentMode: entry.consentMode,
  })
}

async function demoClient(page: Page): Promise<string> {
  const clients = await query<
    { id: string; name: string }[] | { data: { id: string; name: string }[] }
  >(page, 'clients.list', {})
  const list = Array.isArray(clients) ? clients : clients.data
  const found = list.find((client) => client.name === 'Demo client')
  if (!found) throw new Error('the dev seed has no Demo client')
  return found.id
}

async function categoryIds(page: Page, projectId: string): Promise<Record<string, string>> {
  const { categories } = await query<{ categories: { id: string; key: string }[] }>(
    page,
    'projects.services',
    { projectId }
  )
  return Object.fromEntries(categories.map((category) => [category.key, category.id]))
}

/** A mutation as the admin sends it, with the session's CSRF token. */
async function mutate<Result = unknown>(
  page: Page,
  mutation: string,
  args: Record<string, unknown>
): Promise<Result> {
  return reactive<Result>(page, 'mutate', { mutation, args })
}

async function query<Result = unknown>(
  page: Page,
  name: string,
  args: Record<string, unknown>
): Promise<Result> {
  return reactive<Result>(page, 'subscribe', { query: name, args })
}

async function reactive<Result>(
  page: Page,
  endpoint: string,
  body: Record<string, unknown>
): Promise<Result> {
  const { status, json } = await page.evaluate(
    async ({ endpoint, body }) => {
      const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '')
      const response = await fetch(`/rq/${endpoint}`, {
        method: 'POST',
        headers: {
          'content-type': 'application/json',
          accept: 'application/json',
          'x-xsrf-token': token,
        },
        body: JSON.stringify(body),
      })
      return { status: response.status, json: await response.json().catch(() => null) }
    },
    { endpoint, body }
  )
  if (status !== 200)
    throw new Error(
      `/rq/${endpoint} ${JSON.stringify(body).slice(0, 120)}: ${status} ${JSON.stringify(json).slice(0, 400)}`
    )
  return (json as { result: Result }).result
}

/** A page of the admin's origin, for its mutations and queries. */
async function adminPage(context: BrowserContext, install: Install): Promise<Page> {
  const page = await context.newPage()
  await page.goto(`${install.url}/up`)
  return page
}

async function signedIn(browser: Browser, install: Install, role: string): Promise<BrowserContext> {
  const context = await browser.newContext({ locale: 'en-GB' })
  const page = await context.newPage()
  await page.goto(`${install.url}/dev/login/${role}`)
  await page.waitForURL(`${install.url}/`)
  await page.close()
  return context
}

/** Every published config and locale file against docs/contracts/schema.v1.json. */
async function validatePublished(install: Install): Promise<void> {
  const errors: string[] = []
  for (const file of (await readdir(install.publishRoot, { recursive: true })).map(String)) {
    const path = join(install.publishRoot, file)
    if (/^p_[a-z0-9]+\.v\d+\.js$/.test(file))
      errors.push(...schemaErrors('Config', configOf(await Bun.file(path).text())))
    else if (file.endsWith('.json'))
      errors.push(...schemaErrors('LocaleFile', await Bun.file(path).json()))
  }
  check(
    'A6, B1',
    errors.length === 0,
    `the published configs and locale files validate against the schema${errors.length ? `: ${errors.slice(0, 3).join('; ')}` : ''}`
  )
}

async function localeFile(install: Install, key: string, locale: string): Promise<LocaleFile> {
  const config = configOf(await Bun.file(join(install.publishRoot, `p_${key}.js`)).text())
  return Bun.file(join(install.publishRoot, `l/${key}.v${config.version}/${locale}.json`)).json()
}

async function liveConfig(install: Install, key: string): Promise<Config> {
  return configOf(await Bun.file(join(install.publishRoot, `p_${key}.js`)).text())
}

function configOf(source: string): Config {
  return JSON.parse(source.slice('self.crumbConfig='.length, source.indexOf(';\n')))
}

// ---------------------------------------------------------------------------
// The visitor

/** A visitor's page that records every `__tcfapi` event from IAB's stub above the crumb tag, the Consent Mode commands and the requests. */
async function visitor(
  browser: Browser,
  url: string,
  options: { context?: BrowserContext; colorScheme?: 'light' | 'dark' } = {}
) {
  const context =
    options.context ??
    (await browser.newContext({
      colorScheme: options.colorScheme ?? 'light',
      viewport: { width: 1280, height: 900 },
    }))
  if (!options.context) {
    await context.addInitScript(() => {
      const recorder = window as unknown as {
        __events: unknown[]
        __tcfapi: (...call: unknown[]) => unknown
        __firstPing?: unknown
      }
      recorder.__events = []
      const queue: unknown[][] = []
      recorder.__tcfapi = (...call: unknown[]) => (call.length ? queue.push(call) : queue)
      recorder.__tcfapi(
        'addEventListener',
        2,
        (data: {
          eventStatus: string
          tcString: string
          listenerId: number
          addtlConsent?: string
        }) =>
          recorder.__events.push({
            eventStatus: data.eventStatus,
            tcString: data.tcString,
            listenerId: data.listenerId,
            addtlConsent: data.addtlConsent,
          })
      )
      // A1: ping at the first element the parser adds after the crumb tag, where a vendor tag in <head> would run.
      new MutationObserver((_records, observer) => {
        const tag = document.querySelector("script[src*='/p_']")
        if (!tag?.nextElementSibling) return
        observer.disconnect()
        const api = recorder.__tcfapi as (
          command: string,
          version: number,
          callback: (ping: unknown) => void
        ) => void
        api('ping', 2, (ping) => (recorder.__firstPing = ping))
      }).observe(document, { childList: true, subtree: true })
    })
    // Routing turns the HTTP cache off, so a reload loads the newest pointer.
    await context.route('**/*', (route) => route.continue())
  }
  const page = await context.newPage()
  const requests: string[] = []
  page.on('request', (request) => requests.push(request.url()))
  page.on('pageerror', (error) => check('page error', false, error.message))
  await page.goto(url, { waitUntil: 'load' })
  return { context, page, requests }
}

const banner = (page: Page) => page.locator('[data-crumb-banner] .layer').first()
const firstLayer = (page: Page) => banner(page).locator('.tcf')
const settingsDialog = (page: Page) => page.getByRole('dialog', { name: 'Choose what to allow' })
const section = (page: Page) => settingsDialog(page).locator('.tcf')
const group = (page: Page, heading: string) =>
  section(page).locator(`h3:text-is("${heading}") + ul`)
type Recorded = Pick<TcData, 'eventStatus' | 'tcString' | 'listenerId' | 'addtlConsent'>
const events = (page: Page) =>
  page.evaluate(() => (window as unknown as { __events: Recorded[] }).__events)
const stored = (page: Page) => page.evaluate(() => localStorage.getItem('crumb-tcf'))
const cookieNames = async (context: BrowserContext) =>
  (await context.cookies()).map((cookie) => cookie.name)

async function until(page: Page, status: TcData['eventStatus']): Promise<Recorded> {
  await page.waitForFunction(
    (status) =>
      (window as unknown as { __events: Recorded[] }).__events.some(
        (event) => event.eventStatus === status && event.tcString
      ),
    status
  )
  return (await events(page)).filter((event) => event.eventStatus === status).at(-1) as Recorded
}

const call = <Value = unknown>(
  page: Page,
  command: string,
  version: unknown = 2,
  parameter?: unknown
) =>
  page.evaluate(
    ([command, version, parameter]) =>
      new Promise<[unknown, boolean]>((resolve) =>
        (window as unknown as { __tcfapi: (...call: unknown[]) => void }).__tcfapi(
          command,
          version,
          (value: unknown, success: boolean) => resolve([value, success]),
          parameter
        )
      ),
    [command, version, parameter] as const
  ) as Promise<[Value, boolean]>

const tcData = async (page: Page): Promise<TcData> => (await call<TcData>(page, 'getTCData'))[0]

/** Every Consent Mode command pushed to the dataLayer. */
const dataLayer = (page: Page) =>
  page.evaluate(() =>
    ((window as unknown as { dataLayer?: IArguments[] }).dataLayer ?? []).map(
      (entry) => Array.from(entry) as [string, string, Record<string, string>]
    )
  )
const lastUpdate = async (page: Page) =>
  (await dataLayer(page))
    .filter(([command, type]) => command === 'consent' && type === 'update')
    .at(-1)?.[2]

/** iabtcf-es's reading of a TC string, as plain ID lists. */
function decoded(tcString: string) {
  const model = TCString.decode(tcString)
  const ids = (vector: { forEach(each: (value: boolean, id: number) => void): void }) => {
    const set: number[] = []
    vector.forEach((value, id) => value && set.push(id))
    return set
  }
  const restrictions = model.publisherRestrictions
  return {
    created: model.created,
    lastUpdated: model.lastUpdated,
    cmpId: Number(model.cmpId),
    cmpVersion: Number(model.cmpVersion),
    consentLanguage: model.consentLanguage,
    vendorListVersion: Number(model.vendorListVersion),
    policyVersion: Number(model.policyVersion),
    isServiceSpecific: model.isServiceSpecific,
    useNonStandardTexts: model.useNonStandardTexts,
    publisherCountryCode: model.publisherCountryCode,
    purposeConsents: ids(model.purposeConsents),
    purposeLegitimateInterests: ids(model.purposeLegitimateInterests),
    specialFeatureOptins: ids(model.specialFeatureOptins),
    vendorConsents: ids(model.vendorConsents),
    vendorLegitimateInterests: ids(model.vendorLegitimateInterests),
    vendorsDisclosed: ids(model.vendorsDisclosed),
    restrictions: Object.fromEntries(
      restrictions
        .getRestrictions()
        .map(
          (restriction) =>
            [
              `${restriction.purposeId}:${restriction.restrictionType}`,
              restrictions.getVendors(restriction),
            ] as const
        )
    ) as Record<string, number[]>,
  }
}
type Decoded = ReturnType<typeof decoded>

/** Whether the page requested `path` (any path when left out) from the fake vendor `host`, on whatever port. */
const loaded = (requests: string[], host: string, path?: string) =>
  requests.some((request) => {
    const url = new URL(request)
    return url.hostname === host && (path === undefined || url.pathname === path)
  })
const same = (a: unknown, b: unknown) => JSON.stringify(a) === JSON.stringify(b)
const sorted = (ids: number[]) => [...ids].sort((a, b) => a - b)

/** The catalogue's technical checks on any TC string the harness reads (CC tech 6 to 13). */
function stringChecks(label: string, tcString: string, latest = iab.version): Decoded {
  const model = decoded(tcString)
  const midnight = (date: Date) => date.getTime() % DAY === 0
  const segments = tcString.split('.')
  check(
    'CC tech 6',
    model.vendorListVersion > 0 && model.vendorListVersion <= latest,
    `${label}: GVL version ${model.vendorListVersion} is above 0 and at most the latest, ${latest}`
  )
  check(
    'CC tech 7 (A13)',
    model.vendorListVersion >= latest - 1,
    `${label}: GVL version ${model.vendorListVersion} is the current or the penultimate (${latest})`
  )
  const highest = Math.max(...Object.keys(fixtureGvl.vendors).map(Number))
  check(
    'CC tech 8',
    Math.max(0, ...model.vendorConsents, ...model.vendorLegitimateInterests) <= highest,
    `${label}: no vendor signal above the GVL's highest vendor ID, ${highest}`
  )
  check(
    'CC tech 9 (A9)',
    !model.purposeLegitimateInterests.some((id) => [1, 3, 4, 5, 6].includes(id)),
    `${label}: no legitimate interest for purposes 1, 3, 4, 5 or 6 (${model.purposeLegitimateInterests.join(', ') || 'none'})`
  )
  check(
    'CC tech 10 (A7)',
    model.created.getTime() === model.lastUpdated.getTime(),
    `${label}: Created equals LastUpdated`
  )
  check(
    'CC tech 11 (A7)',
    midnight(model.created) && midnight(model.lastUpdated),
    `${label}: Created and LastUpdated are a day, hours to seconds zeroed (${model.created.toISOString()})`
  )
  check(
    'CC tech 12 (A12)',
    ![...model.vendorConsents, ...model.vendorLegitimateInterests].some((id) =>
      iab.deleted.includes(id)
    ),
    `${label}: no signal for a vendor the GVL marks deleted${iab.deleted.length ? ` (${iab.deleted.join(', ')})` : ''}`
  )
  // The disclosed vendors segment is segment type 3, whose first base64url character is between I and P.
  check(
    'CC tech 13 (A6)',
    segments.length === 2 &&
      /^[I-P]/.test(segments[1] ?? '') &&
      model.vendorsDisclosed.includes(755),
    `${label}: the core string is followed by the disclosed vendors segment, Google (755) disclosed`
  )
  check(
    'CC pol 13, A8, A19',
    model.isServiceSpecific &&
      !model.useNonStandardTexts &&
      model.cmpId === CMP_ID &&
      /^[A-Z]{2}$/.test(model.consentLanguage) &&
      model.publisherCountryCode === 'AT',
    `${label}: service specific, standard texts (UseNonStandardTexts 0, no stacks), CMP ${model.cmpId}, language ${model.consentLanguage}, publisher country ${model.publisherCountryCode}`
  )
  return model
}

/** The publisher restrictions of type 1 for purposes 2 and 7, limited to the config's vendors (A17). */
function restrictionsOf(model: Decoded, vendors = VENDORS): Record<string, number[]> {
  return Object.fromEntries(
    Object.entries(model.restrictions).map(([key, ids]) => [
      key,
      ids.filter((id) => vendors.includes(id)),
    ])
  )
}

function expectedRestrictions(vendors = VENDORS): Record<string, number[]> {
  return Object.fromEntries(
    RESTRICTED.map((purpose) => [
      `${purpose}:1`,
      vendors.filter((id) => (fixtureGvl.vendors[id]?.flexiblePurposes ?? []).includes(purpose)),
    ])
  )
}

/** Consent records of the install, newest last. */
function records(
  install: Install
): { tc_string: string | null; ac_string: string | null; choices: string }[] {
  const db = new Database(install.env.DB_DATABASE, { readonly: true })
  try {
    return db
      .query<{ tc_string: string | null; ac_string: string | null; choices: string }, []>(
        'select tc_string, ac_string, choices from consent_records order by created_at, id'
      )
      .all()
  } finally {
    db.close()
  }
}

// ---------------------------------------------------------------------------
// The first visit: the API, nothing written without a click, the first layer

async function firstVisit(browser: Browser, install: Install, texts: LocaleFile): Promise<void> {
  const tcf = texts.tcf
  if (!tcf) throw new Error('the published locale file has no tcf section')
  const { context, page, requests } = await visitor(browser, site('blog-tcf.localhost'))
  await banner(page).waitFor()
  const shown = await until(page, 'cmpuishown')

  // A1 and the API before anything else.
  const firstPing = await page.evaluate(
    () => (window as unknown as { __firstPing?: PingReturn }).__firstPing
  )
  check(
    'A1',
    firstPing?.cmpLoaded === true &&
      firstPing.cmpStatus === 'loaded' &&
      (await page.evaluate(() => !!document.querySelector('iframe[name=__tcfapiLocator]'))),
    '__tcfapi answers ping before the first tag after the crumb tag runs, with the __tcfapiLocator frame and no request of its own'
  )
  const [ping, pinged] = await call<PingReturn>(page, 'ping')
  const registered = await page.evaluate(() => {
    let answer: { data: TcData; success: boolean } | undefined
    ;(window as unknown as { __tcfapi: (...call: unknown[]) => void }).__tcfapi(
      'addEventListener',
      2,
      (data: TcData, success: boolean) => (answer ??= { data, success })
    )
    return answer
  })
  const listenerId = registered?.data.listenerId ?? 0
  const [removed, removedOk] = await call<boolean>(page, 'removeEventListener', 2, listenerId)
  const [unknown] = await call<boolean>(page, 'removeEventListener', 2, 999)
  const [versionOne, versionOneOk] = await call(page, 'ping', 1)
  check(
    'CC tech 4 (A2)',
    pinged &&
      same(ping, {
        gdprApplies: true,
        cmpLoaded: true,
        cmpStatus: 'loaded',
        displayStatus: 'visible',
        apiVersion: '2.2',
        cmpVersion: 1,
        cmpId: CMP_ID,
        gvlVersion: 172,
        tcfPolicyVersion: 5,
      }) &&
      registered?.success === true &&
      listenerId > 0 &&
      removed === true &&
      removedOk &&
      unknown === false &&
      versionOne === null &&
      !versionOneOk,
    `ping, addEventListener (listener ${listenerId}) and removeEventListener answer as CMP API v2.2 asks; an unknown listener and version 1 are refused`
  )
  check(
    'A3',
    registered !== undefined && registered.data.cmpStatus === 'loaded',
    `addEventListener calls back in the registration tick (${registered?.data.eventStatus})`
  )
  const [legacy, legacyOk] = await call<TcData>(page, 'getTCData')
  check(
    'A5',
    legacyOk && legacy.tcString === shown.tcString,
    'the deprecated getTCData answers with the same TC string'
  )
  check(
    'A4',
    ping.displayStatus === 'visible' && firstPing?.displayStatus === 'hidden',
    `displayStatus is hidden before the layer shows and visible while it does`
  )
  check(
    'E1, E2, A3',
    !requests.some((url) => url.includes('/region')) && (await tcData(page)).gdprApplies,
    'gdprApplies is true and no region is looked up: TCF is opt-in everywhere'
  )

  // CC tech 1: before a choice, no consent at all.
  const before = decoded(shown.tcString)
  const preEvents = await events(page)
  check(
    'CC tech 1 (A10)',
    preEvents[0]?.eventStatus === 'cmpuishown' &&
      preEvents[0].tcString === '' &&
      before.purposeConsents.length === 0 &&
      before.vendorConsents.length === 0 &&
      before.specialFeatureOptins.length === 0,
    `before a choice there is first no TC string, then one with every consent signal off (legitimate interests only: purposes ${before.purposeLegitimateInterests.join(', ')})`
  )
  stringChecks('before a choice', shown.tcString)
  check(
    'A17',
    same(restrictionsOf(before), expectedRestrictions()),
    `publisher restrictions of type 1: ${JSON.stringify(restrictionsOf(before))}`
  )

  // Nothing writes consent without a click in a TCF layer on screen.
  await page.evaluate(() => {
    const crumb = (
      window as unknown as { crumb: { acceptAll(): void; accept(categories: string[]): void } }
    ).crumb
    crumb.acceptAll()
    crumb.accept(['analytics', 'marketing'])
  })
  await page.keyboard.press('Escape')
  await page.waitForTimeout(800)
  const afterApi = await tcData(page)
  check(
    'CC tech 1, CC proc 1 (A10)',
    (await stored(page)) === null &&
      !(await cookieNames(context)).some((name) => name === 'crumb' || name === 'crumb-tcf') &&
      Object.values(afterApi.purpose.consents).every((value) => !value) &&
      Object.values(afterApi.vendor.consents).every((value) => !value) &&
      records(install).length === 0 &&
      (await banner(page).isVisible()),
    'crumb.acceptAll(), crumb.accept() and Escape write no consent, store nothing, send no record and leave the banner up'
  )
  check(
    'F1, F4',
    !loaded(requests, 'ads.localhost') &&
      !loaded(requests, 'tags.localhost') &&
      (await lastUpdate(page)) === undefined,
    'before a choice neither the limited ads tag nor GA4 loads, and Consent Mode stays at its denied default'
  )
  await page.reload()
  await banner(page).waitFor()
  check(
    'CC tech 1 (A10)',
    (await stored(page)) === null && records(install).length === 0,
    'a reload without a choice asks again and still stores nothing'
  )
  await until(page, 'cmpuishown')

  // The first layer (CC pol 1 to 13).
  check(
    'CC pol 1 (C1)',
    same(
      await banner(page).evaluate((layer) => [
        layer.tagName,
        layer.matches(':modal'),
        layer.getAttribute('data-layout'),
      ]),
      ['DIALOG', true, 'modal']
    ) &&
      (await page.evaluate(() =>
        document.elementFromPoint(5, 5)?.hasAttribute('data-crumb-banner')
      )) === true,
    'the first layer is a modal dialog over the whole page: the backdrop takes every click'
  )
  check(
    'CC pol 2',
    (await banner(page)
      .getByText(/terms and conditions/i)
      .count()) === 0 &&
      (await page.evaluate(() => location.pathname)) === '/' &&
      (await banner(page)
        .locator('a, button')
        .evaluateAll((items) => items.every((item) => !item.closest('main, article')))),
    'the layer is a dialog of its own, apart from the page and from the privacy policy, which it only links'
  )
  const paragraphs = await firstLayer(page).locator('.text').allTextContents()
  const intro = paragraphs[0] ?? ''
  const vendorCount = tcf.vendors.length
  check(
    'CC pol 3 (C2)',
    intro === tcf.labels.intro.replace('{vendors}', String(vendorCount)) &&
      intro.includes('store and access information on your device, such as cookies'),
    'the first layer says that partners store and access information on the device'
  )
  check(
    'CC pol 4 (C2)',
    intro.includes('process personal data'),
    'the first layer says that partners process personal data'
  )
  check(
    'CC pol 5 (C2)',
    /personal data, such as unique identifiers and browsing data/.test(intro),
    'the first layer gives examples of the personal data: unique identifiers and browsing data'
  )
  const vendorsLink = firstLayer(page).getByRole('button', {
    name: `${tcf.labels.vendors} (${vendorCount})`,
  })
  check(
    'CC pol 6 (C2)',
    (await vendorsLink.count()) === 1,
    `the first layer links the list of the ${vendorCount} partners directly`
  )
  const used = (pick: (vendor: TcfVendor) => number[]) =>
    sorted([...new Set(tcf.vendors.flatMap(pick))])
  const usedPurposes = used((vendor) => [...vendor.purposes, ...vendor.legIntPurposes])
  const purposeLine = `${tcf.labels.purposes}: ${usedPurposes.map((id) => tcf.purposes[id]?.name).join(', ')}`
  const specialLine = `${tcf.labels.specialFeatures}: ${used((vendor) => vendor.specialFeatures)
    .map((id) => tcf.specialFeatures[id]?.name)
    .join(', ')}`
  check(
    'CC pol 7 (C2)',
    paragraphs.includes(purposeLine) && paragraphs.includes(specialLine),
    `the first layer names every purpose and special feature the partners use, by IAB's standard names (${usedPurposes.length} purposes)`
  )
  check(
    'CC pol 8 (C2)',
    intro.includes('Your choices apply to this website only'),
    'the first layer says the choice is service specific: this website only'
  )
  check(
    'CC pol 9 (C3)',
    paragraphs.includes(tcf.labels.resurface ?? '-'),
    'the first layer says the choice can be withdrawn at any time, and how: the cookie button on every page'
  )
  const actions = await banner(page).locator('.choose, .actions > *').allTextContents()
  check(
    'CC pol 10 (C4)',
    same(actions, ['Choose what to allow', 'Reject all', 'Accept all']),
    `the first layer has calls to consent and to customise: ${actions.join(', ')}`
  )
  for (const scheme of ['light', 'dark'] as const) {
    const look =
      scheme === 'light'
        ? page
        : (await visitor(browser, site('blog-tcf.localhost'), { colorScheme: 'dark' })).page
    await banner(look).waitFor()
    const buttons = banner(look).locator('.actions > .button')
    const [a, b] = [await treatment(buttons.nth(0)), await treatment(buttons.nth(1))]
    check(
      'CC pol 11 (C5)',
      a.font === b.font && a.contrast >= 5 && b.contrast >= 5,
      `${scheme}: Reject all and Accept all share font, size and style (${a.font}) and have ${a.contrast.toFixed(1)}:1 and ${b.contrast.toFixed(1)}:1`
    )
    if (look !== page) await look.context().close()
  }
  check(
    'CC pol 12 (C2)',
    intro.includes(`our ${vendorCount} partners`),
    `the first layer gives the number of partners: ${vendorCount}`
  )
  check(
    'CC pol 13',
    !paragraphs.some((text) => /stack/i.test(text)),
    'no stacks, so no modified stack descriptions: UseNonStandardTexts stays 0 (see the string checks)'
  )
  check(
    'CC pol 17, 18 (C6)',
    intro.includes(
      'Some partners rely on their legitimate interest instead of your consent; you can object to that in the settings.'
    ) &&
      (await firstLayer(page)
        .getByRole('button', { name: tcf.labels.legitimateInterestLink ?? '-' })
        .count()) === 1,
    'the first layer names legitimate interest and the right to object, and links to the controls for it'
  )
  const google = tcf.vendors.find((vendor) => vendor.id === 755)
  check(
    'C16',
    paragraphs.some((text) => text.startsWith(tcf.labels.google ?? '-')) &&
      (await firstLayer(page)
        .locator('.text', { hasText: tcf.labels.google ?? '-' })
        .getByRole('link')
        .getAttribute('href')) === google?.privacyUrl &&
      google?.privacyUrl === 'https://business.safety.google/privacy/',
    'with Google among the partners the first layer says what Google does with the data and links business.safety.google/privacy'
  )
  check(
    'CC pol 16 (B5)',
    paragraphs.includes(
      (tcf.labels.additionalConsentIntro ?? '-').replace('{providers}', String(ATPS.length))
    ),
    "the first layer counts Google's ad tech providers apart from the TCF partners"
  )

  // CC tech 2: Reject all.
  await banner(page).getByRole('button', { name: 'Reject all' }).click()
  const rejected = await until(page, 'useractioncomplete')
  const reject = decoded(rejected.tcString)
  check(
    'CC tech 2 (A11)',
    reject.purposeConsents.length === 0 &&
      reject.vendorConsents.length === 0 &&
      reject.specialFeatureOptins.length === 0 &&
      reject.purposeLegitimateInterests.length === 0 &&
      reject.vendorLegitimateInterests.length === 0,
    'Reject all sets every purpose, vendor and special feature consent off, and objects to every legitimate interest'
  )
  stringChecks('after Reject all', rejected.tcString)
  check(
    'A4',
    (await call<PingReturn>(page, 'ping'))[0].displayStatus === 'hidden',
    'displayStatus is hidden again once the choice closed the layer'
  )
  check(
    'B1',
    rejected.addtlConsent === `2~~dv.${ATPS.join('.')}` &&
      consentedAc(rejected.addtlConsent).length === 0,
    `after Reject all the AC string consents to no provider: ${rejected.addtlConsent}`
  )
  await page.waitForTimeout(1200)
  check(
    'F4',
    loaded(requests, 'ads.localhost', '/ads.js') && !loaded(requests, 'tags.localhost'),
    'after Reject all the ads tag left to TCF loads for limited ads, GA4 does not'
  )
  const denied = await lastUpdate(page)
  check(
    'F1, F2',
    denied?.ad_storage === 'denied' &&
      denied.ad_user_data === 'denied' &&
      denied.ad_personalization === 'denied',
    'after Reject all Consent Mode denies every ad signal'
  )
  const row = records(install).at(-1)
  check(
    'D2, B6, CC proc 1',
    row?.tc_string === rejected.tcString && row.ac_string === rejected.addtlConsent,
    'the record holds exactly the TC and AC strings the API answers'
  )
  await context.close()
}

/** Font treatment and WCAG contrast of a button's label on its background. */
const treatment = (button: Locator) =>
  button.evaluate((node) => {
    const luminance = (color: string) => {
      const scale = color.startsWith('color') ? 1 : 255
      const [r = 0, g = 0, b = 0] = (color.match(/[\d.]+/g) ?? []).map((part) => {
        const channel = Number(part) / scale
        return channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4
      })
      return 0.2126 * r + 0.7152 * g + 0.0722 * b
    }
    const style = getComputedStyle(node)
    const [lighter = 0, darker = 0] = [
      luminance(style.color),
      luminance(style.backgroundColor),
    ].sort((a, b) => b - a)
    return {
      font: `${style.fontFamily} ${style.fontSize} ${style.fontStyle} ${style.fontWeight}`,
      contrast: (lighter + 0.05) / (darker + 0.05),
    }
  })

// ---------------------------------------------------------------------------
// The settings layer (CC pol 14 to 30)

async function settingsLayer(browser: Browser, texts: LocaleFile): Promise<void> {
  const tcf = texts.tcf
  if (!tcf) return
  const { context, page } = await visitor(browser, site('blog-tcf.localhost'))
  await until(page, 'cmpuishown')
  await firstLayer(page)
    .getByRole('button', { name: `${tcf.labels.vendors} (${tcf.vendors.length})` })
    .click()
  await settingsDialog(page).waitFor()
  const tcfSection = section(page)

  // Purposes, features: IAB's names, texts and illustrations, features without controls.
  const purposes = group(page, tcf.labels.purposes).locator('> li')
  const shownPurposes = await purposes.evaluateAll((items) =>
    items.map((item) => {
      const about = item.querySelector('details')
      return {
        name: about?.querySelector('summary')?.textContent,
        description: about?.querySelector(':scope > p')?.textContent,
        illustrations: Array.from(about?.querySelectorAll('li') ?? [], (li) => li.textContent),
      }
    })
  )
  const purposeIds = sorted([
    ...new Set(tcf.vendors.flatMap((vendor) => [...vendor.purposes, ...vendor.legIntPurposes])),
  ])
  const standard = purposeIds.map((id) => ({
    name: tcf.purposes[id]?.name,
    description: tcf.purposes[id]?.description,
    illustrations: tcf.purposes[id]?.illustrations,
  }))
  const gvlNames = purposeIds.map((id) => fixtureGvl.purposes[id]?.name)
  check(
    'CC pol 14, 15 (C7)',
    same(shownPurposes, standard) &&
      same(
        standard.map((item) => item.name),
        gvlNames
      ),
    `the settings layer shows each of the ${purposeIds.length} purposes with the GVL's standard name, user-friendly text and illustrations`
  )
  const features = group(page, tcf.labels.features)
  const featureIds = sorted([...new Set(tcf.vendors.flatMap((vendor) => vendor.features))])
  check(
    'CC pol 14 (C7)',
    same(
      await features.locator('> li > details > summary').allTextContents(),
      featureIds.map((id) => tcf.features[id]?.name)
    ) &&
      (await features.locator('input, button').count()) === 0 &&
      (await group(page, tcf.labels.specialPurposes).locator('input, button').count()) === 0 &&
      (await tcfSection
        .locator(`h3:text-is("${tcf.labels.features}") + ul + .text`)
        .textContent()) === tcf.standardTexts?.features,
    "features show their standard names and IAB's standard feature explanation, and neither features nor special purposes have controls"
  )
  check(
    'CC pol 14 (C7)',
    (await tcfSection.locator('.text').first().textContent()) === tcf.labels.specialPurposesNotice,
    'the settings layer says that vendor choices cover purposes and special features only (Appendix B(f))'
  )
  const atps = tcfSection.locator('#crumb-tcf-atps ~ ul > li')
  check(
    'CC pol 16 (B4, B5)',
    same(await tcfSection.locator('h3').allTextContents(), [
      tcf.labels.purposes,
      tcf.labels.specialFeatures,
      tcf.labels.specialPurposes,
      tcf.labels.features,
      tcf.labels.dataCategories,
      tcf.labels.vendors,
      tcf.labels.additionalConsent,
    ]) &&
      same(
        await atps.locator('strong').allTextContents(),
        (tcf.atps ?? []).map((atp) => atp.name)
      ) &&
      (await tcfSection
        .locator('#crumb-tcf-vendors + ul')
        .getByText(new RegExp((tcf.atps ?? []).map((atp) => atp.name).join('|')))
        .count()) === 0,
    "Google's ad tech providers are a section of their own after the TCF partners, each named with its privacy link"
  )

  // Per vendor: purposes, special purposes, features, special features, legal bases, retention, storage, links.
  const vendors = group(page, tcf.labels.vendors).locator('> li')
  const vendorRows = await vendors.evaluateAll((items) =>
    items.map((item) => ({
      name: item.querySelector('summary')?.textContent,
      facts: Array.from(item.querySelectorAll('details > p'), (p) => p.textContent ?? ''),
      links: Array.from(item.querySelectorAll('details a'), (a) => a.getAttribute('href')),
      switches: Array.from(
        item.querySelectorAll(':scope > label input'),
        (input) => (input as HTMLInputElement).dataset.tcf
      ),
    }))
  )
  const vendorsOk = tcf.vendors.every((vendor, index) => {
    const row = vendorRows[index]
    if (!row || row.name !== vendor.name) return false
    const fact = (label: string) => row.facts.find((fact) => fact.startsWith(`${label}: `)) ?? ''
    const consentPurposes = vendor.purposes.length > 0 ? fact(tcf.labels.consent) : 'none'
    return (
      consentPurposes !== '' &&
      (vendor.specialPurposes.length === 0 || fact(tcf.labels.specialPurposes) !== '') &&
      (vendor.features.length === 0 || fact(tcf.labels.features) !== '') &&
      (vendor.specialFeatures.length === 0 || fact(tcf.labels.specialFeatures) !== '') &&
      row.links.includes(vendor.privacyUrl)
    )
  })
  check(
    'CC pol 19 (C9)',
    vendorsOk && vendorRows.length === VENDORS.length,
    'each partner lists its purposes by legal basis, special purposes, features, special features and its privacy policy link'
  )
  const purposeSwitches = await purposes
    .locator('label input')
    .evaluateAll((inputs) => inputs.map((input) => (input as HTMLInputElement).dataset.tcf))
  check(
    'CC pol 19, 23 (C9)',
    purposeSwitches.some((key) => key?.startsWith('p')) &&
      purposeSwitches.some((key) => key?.startsWith('l')) &&
      vendorRows.every(
        (row) =>
          row.switches.some((key) => key?.startsWith('v')) &&
          row.switches.some((key) => key?.startsWith('w'))
      ),
    'granular switches per purpose and per partner, for consent and for legitimate interest'
  )
  const specialFeatureSwitches = await group(page, tcf.labels.specialFeatures)
    .locator('label input')
    .evaluateAll((inputs) => inputs.map((input) => (input as HTMLInputElement).dataset.tcf))
  const specialFeatureIds = sorted([
    ...new Set(tcf.vendors.flatMap((vendor) => vendor.specialFeatures)),
  ])
  check(
    'CC pol 20 (C9)',
    same(
      specialFeatureSwitches,
      specialFeatureIds.map((id) => `f${id}`)
    ),
    `an opt-in switch for each special feature used (${specialFeatureIds.join(', ')})`
  )
  const states = await tcfSection
    .locator('input[data-tcf]')
    .evaluateAll((inputs) =>
      inputs.map(
        (input) =>
          [
            (input as HTMLInputElement).dataset.tcf ?? '',
            (input as HTMLInputElement).checked,
          ] as const
      )
    )
  check(
    'CC pol 21 (C9)',
    states.every(([key, on]) => (/^[pvfa]/.test(key) ? !on : on)),
    `every consent switch is off by default (${states.filter(([key]) => /^[pvfa]/.test(key)).length}); legitimate interests are on until objected to`
  )
  const liVendors = tcf.vendors.filter((vendor) => vendor.legIntPurposes.length > 0)
  check(
    'CC pol 22 (C9)',
    liVendors.every((vendor) => {
      const row = vendorRows[tcf.vendors.indexOf(vendor)]
      return (
        !!row?.facts.some((fact) => fact.startsWith(`${tcf.labels.legitimateInterest}: `)) &&
        !!row.facts.some((fact) => fact.startsWith(`${tcf.labels.dataCategories}: `))
      )
    }),
    'each partner relying on legitimate interest names the purposes it claims it for and the data it uses'
  )
  check(
    'CC pol 24 (C11)',
    tcf.vendors.every((vendor, index) => {
      const row = vendorRows[index]
      if (!row) return false
      const days =
        vendor.cookieMaxAgeSeconds === null ? null : Math.ceil(vendor.cookieMaxAgeSeconds / 86400)
      return (
        (days === null ||
          row.facts.some(
            (fact) =>
              fact.startsWith(tcf.labels.cookies.replace('{days}', String(days))) &&
              (!vendor.cookieRefresh || fact.includes(tcf.labels.cookieRefresh ?? '-'))
          )) &&
        (!vendor.deviceStorageDisclosureUrl ||
          row.links.includes(vendor.deviceStorageDisclosureUrl))
      )
    }),
    'each partner shows its longest cookie lifetime, whether it is renewed, and links its device storage disclosure'
  )
  const counts = await purposes.evaluateAll((items) =>
    items.map((item) =>
      Array.from(
        item.querySelectorAll(':scope > details:not(:first-child) > summary'),
        (summary) => summary.textContent
      )
    )
  )
  const restricted = (vendor: TcfVendor) => ({
    consent: [
      ...vendor.purposes,
      ...vendor.legIntPurposes.filter(
        (id) => RESTRICTED.includes(id) && vendor.flexiblePurposes.includes(id)
      ),
    ],
    li: vendor.legIntPurposes.filter(
      (id) => !(RESTRICTED.includes(id) && vendor.flexiblePurposes.includes(id))
    ),
  })
  const expectedCounts = purposeIds.map((id) => {
    const consent = tcf.vendors.filter((vendor) => restricted(vendor).consent.includes(id)).length
    const li = tcf.vendors.filter((vendor) => restricted(vendor).li.includes(id)).length
    return [
      ...(consent ? [(tcf.labels.consentVendors ?? '').replace('{count}', String(consent))] : []),
      ...(li ? [(tcf.labels.legitimateInterestVendors ?? '').replace('{count}', String(li))] : []),
    ]
  })
  check(
    'CC pol 25 (C8, A17)',
    same(counts, expectedCounts),
    'each purpose shows how many partners ask for consent and how many rely on legitimate interest, after the publisher restrictions'
  )
  check(
    'CC pol 26',
    liVendors.every(
      (vendor) =>
        !vendor.legIntClaimUrl ||
        vendorRows[tcf.vendors.indexOf(vendor)]?.links.includes(vendor.legIntClaimUrl)
    ),
    'each partner relying on legitimate interest links its legitimate interest claim'
  )
  check(
    'CC pol 27',
    tcf.vendors.every((vendor, index) => {
      const days = vendor.retention.purposes[vendor.purposes[0] ?? 0] ?? vendor.retention.standard
      return (
        days === null ||
        !!vendorRows[index]?.facts.some((fact) =>
          fact.includes(tcf.labels.retention.replace('{days}', String(days)))
        )
      )
    }),
    'each partner shows how long it keeps the data for each purpose'
  )
  const categoryIds = sorted([...new Set(tcf.vendors.flatMap((vendor) => vendor.dataCategories))])
  const categories = await group(page, tcf.labels.dataCategories)
    .locator('> li > details')
    .evaluateAll((items) =>
      items.map((item) => [
        item.querySelector('summary')?.textContent,
        item.querySelector(':scope > p')?.textContent,
      ])
    )
  check(
    'CC pol 28 (C10)',
    same(
      categories,
      categoryIds.map((id) => [tcf.dataCategories[id]?.name, tcf.dataCategories[id]?.description])
    ),
    `the categories of data the partners use, with IAB's standard names and descriptions (${categoryIds.length})`
  )
  check(
    'CC pol 29',
    standard.every((item, index) =>
      same(item.illustrations, fixtureGvl.purposes[purposeIds[index] ?? 0]?.illustrations)
    ),
    "the illustrations are the GVL's own, unmodified, so UseNonStandardStacks does not apply"
  )
  check(
    'CC pol 30 (C12)',
    (await tcfSection.locator('.text').last().textContent()) ===
      (tcf.labels.storage ?? '-').replace('{days}', String(REASK_ACCEPT)),
    `the settings layer says how and for how long the choices are stored on the device: ${REASK_ACCEPT} days, as published`
  )
  await context.close()
}

// ---------------------------------------------------------------------------
// Choices: Accept all, single switches, the API after a change, withdrawal

async function choices(browser: Browser, install: Install): Promise<void> {
  const { context, page, requests } = await visitor(browser, site('blog-tcf.localhost'))
  await until(page, 'cmpuishown')
  await banner(page).getByRole('button', { name: 'Accept all' }).click()
  const accepted = await until(page, 'useractioncomplete')
  const all = decoded(accepted.tcString)
  // The partners' consent purposes, and the flexible ones the publisher restrictions move to consent.
  const asked = sorted([
    ...new Set([...VENDORS.flatMap((id) => fixtureGvl.vendors[id]?.purposes ?? []), ...RESTRICTED]),
  ])
  check(
    'CC tech 3 (A12)',
    same(all.vendorConsents, VENDORS) &&
      same(all.purposeConsents, asked) &&
      same(all.specialFeatureOptins, [1]),
    `Accept all consents to exactly the disclosed partners (${all.vendorConsents.join(', ')}), their purposes (${all.purposeConsents.join(', ')}) and special feature 1`
  )
  stringChecks('after Accept all', accepted.tcString)
  check(
    'A17',
    same(restrictionsOf(all), expectedRestrictions()),
    'Accept all carries the publisher restrictions too'
  )
  check(
    'B1, B3',
    accepted.addtlConsent === `2~${ATPS.join('.')}~dv.` &&
      same(consentedAc(accepted.addtlConsent ?? ''), ATPS) &&
      (await tcData(page)).addtlConsent === accepted.addtlConsent,
    `the AC string consents to the three providers and TCData carries it: ${accepted.addtlConsent}`
  )
  const granted = await lastUpdate(page)
  check(
    'F1, F2',
    granted?.ad_storage === 'granted' &&
      granted.ad_user_data === 'granted' &&
      granted.ad_personalization === 'granted',
    'after Accept all Consent Mode grants the ad signals from the TCF choices for Google'
  )
  await page.waitForTimeout(1200)
  check(
    'F4',
    loaded(requests, 'tags.localhost', '/gtag.js'),
    'after Accept all GA4 loads by its category'
  )
  const row = records(install).at(-1)
  check(
    'D2, B6, CC proc 1',
    row?.tc_string === accepted.tcString && row.ac_string === accepted.addtlConsent,
    'the record of Accept all holds the TC and AC strings the API answers'
  )

  // CC pol 31: the settings button on every page, then CC tech 3 for a changed choice.
  await page.goto(site('blog-tcf.localhost', '/post'))
  const reopen = page.locator('[data-crumb-button] .reopen')
  await reopen.waitFor()
  check(
    'CC pol 31 (C14)',
    await reopen.isVisible(),
    'after a choice the settings button is on another page of the site too'
  )
  await reopen.click()
  await settingsDialog(page).waitFor()
  const toggle = (key: string) => section(page).locator(`input[data-tcf="${key}"]`).click()
  // Keep consent to purpose 1 and Google only, object to legitimate interest for purpose 7, consent to one provider.
  for (const key of ['p2', 'p3', 'p4', 'p7', 'v8', 'v21', 'f1', 'l7', 'a89', 'a108'])
    await toggle(key)
  await settingsDialog(page).getByRole('button', { name: 'Save choices' }).click()
  const saved = await until(page, 'useractioncomplete')
  const changed = decoded(saved.tcString)
  const api = await tcData(page)
  check(
    'CC tech 3 (A12)',
    saved.tcString !== accepted.tcString &&
      api.tcString === saved.tcString &&
      same(changed.purposeConsents, [1]) &&
      same(changed.vendorConsents, [755]) &&
      changed.specialFeatureOptins.length === 0 &&
      !changed.purposeLegitimateInterests.includes(7) &&
      changed.purposeLegitimateInterests.length > 0,
    `after a change in the settings the API answers a new TC string that maps the switches: purposes ${changed.purposeConsents.join(', ')}, partners ${changed.vendorConsents.join(', ')}, legitimate interests ${changed.purposeLegitimateInterests.join(', ')}`
  )
  stringChecks('after the settings', saved.tcString)
  check(
    'B1',
    saved.addtlConsent === '2~70~dv.89.108',
    `a single provider is consented, the others disclosed: ${saved.addtlConsent}`
  )

  // CC pol 32: withdrawing takes the same two steps as consenting from the settings.
  await reopen.click()
  await settingsDialog(page).waitFor()
  const withdraw = await treatment(settingsDialog(page).getByRole('button', { name: 'Reject all' }))
  await settingsDialog(page).getByRole('button', { name: 'Reject all' }).click()
  const withdrawn = decoded((await until(page, 'useractioncomplete')).tcString)
  check(
    'CC pol 32 (C15)',
    withdrawn.purposeConsents.length === 0 &&
      withdrawn.vendorConsents.length === 0 &&
      withdraw.contrast >= 5,
    'the settings button and Reject all withdraw every consent in two clicks, with a main button of 5:1'
  )
  await context.close()
}

/** A visitor who accepted all, kept for the re-consent and the vendor list checks. */
async function returningVisitor(browser: Browser): Promise<BrowserContext> {
  const { context, page } = await visitor(browser, site('blog-tcf.localhost'))
  await until(page, 'cmpuishown')
  await banner(page).getByRole('button', { name: 'Accept all' }).click()
  const accepted = await until(page, 'useractioncomplete')
  await page.close()

  const back = await context.newPage()
  await back.goto(site('blog-tcf.localhost'))
  const registered = await back.evaluate(() => {
    let answer: TcData | undefined
    ;(window as unknown as { __tcfapi: (...call: unknown[]) => void }).__tcfapi(
      'addEventListener',
      2,
      (data: TcData) => (answer ??= data)
    )
    return answer
  })
  await back.waitForTimeout(500)
  check(
    'A3, A12',
    registered?.eventStatus === 'tcloaded' &&
      registered.tcString === accepted.tcString &&
      (await banner(back).count()) === 0,
    'a returning visitor gets tcloaded with their TC string in the registration tick, and no banner'
  )
  await back.close()
  return context
}

/** D1 with the page's clock moved forward: an accept is asked again after its days, a reject after its own. */
async function reconsent(browser: Browser): Promise<void> {
  for (const [choice, days] of [
    ['Accept all', REASK_ACCEPT],
    ['Reject all', REASK_REJECT],
  ] as const) {
    const { context, page } = await visitor(browser, site('blog-tcf.localhost'))
    await until(page, 'cmpuishown')
    await banner(page).getByRole('button', { name: choice }).click()
    await until(page, 'useractioncomplete')
    await page.close()
    const asked: boolean[] = []
    for (const later of [days - 1, days + 1]) {
      const next = await context.newPage()
      await next.clock.install({ time: Date.now() + later * DAY })
      await next.goto(site('blog-tcf.localhost'))
      await next.waitForTimeout(600)
      asked.push((await banner(next).count()) > 0 && (await banner(next).isVisible()))
      await next.close()
    }
    check(
      'D1',
      same(asked, [false, true]),
      `after ${choice} the banner stays away for ${days - 1} days and asks again after ${days + 1}`
    )
    await context.close()
  }
}

// ---------------------------------------------------------------------------
// Shared consent across subdomains (group scope, CC pol 8 and E3)

async function sharedConsent(browser: Browser, install: Install, key: string): Promise<void> {
  const texts = await localeFile(install, key, 'en')
  const tcf = texts.tcf
  if (!tcf) throw new Error('the group project has no tcf section')
  const { context, page } = await visitor(browser, site('news.shared.localhost'))
  await until(page, 'cmpuishown')
  const intro = (await firstLayer(page).locator('.text').first().textContent()) ?? ''
  const groupLink = firstLayer(page).locator('.text').first().getByRole('link')
  check(
    'CC pol 8 (E3)',
    intro.startsWith(
      (tcf.labels.groupIntro ?? '-')
        .replace('{vendors}', String(tcf.vendors.length))
        .replace('{domain}', 'shared.localhost')
    ) && (await groupLink.getAttribute('href')) === texts.links?.group,
    'with shared consent the first layer says the choice covers shared.localhost and its subdomains, and links the page about the group'
  )
  await banner(page).getByRole('button', { name: 'Accept all' }).click()
  const accepted = await until(page, 'useractioncomplete')
  stringChecks('group scope', accepted.tcString)
  const other = await context.newPage()
  await other.goto(site('tv.shared.localhost'))
  await other.waitForTimeout(600)
  const there = await tcData(other)
  check(
    'E3',
    (await banner(other).count()) === 0 &&
      there.tcString === accepted.tcString &&
      (await cookieNames(context)).includes('crumb-tcf'),
    'the TC string is kept in a crumb-tcf cookie for shared.localhost, so tv.shared.localhost reads the same choice without asking'
  )
  await context.close()
}

/**
 * Google's legal basis on both levels: purpose 7's legitimate interest left on, Google's objected to. The group has no
 * publisher restriction on purpose 7, so only Google's own objection keeps ad_user_data denied.
 */
async function googleObjection(browser: Browser, install: Install, key: string): Promise<void> {
  const tcf = (await localeFile(install, key, 'en')).tcf
  if (!tcf) throw new Error('the group project has no tcf section')
  const { context, page } = await visitor(browser, site('news.shared.localhost'))
  await until(page, 'cmpuishown')
  await firstLayer(page)
    .getByRole('button', { name: `${tcf.labels.vendors} (${tcf.vendors.length})` })
    .click()
  await settingsDialog(page).waitFor()
  await settingsDialog(page).getByRole('switch', { name: 'Marketing', exact: true }).check()
  const off = ['p7', 'w755']
  for (const toggle of await section(page).locator('input[data-tcf]').all()) {
    const key = await toggle.getAttribute('data-tcf')
    await (off.includes(key ?? '') ? toggle.uncheck() : toggle.check())
  }
  await settingsDialog(page).getByRole('button', { name: 'Save choices' }).click()
  const saved = decoded((await until(page, 'useractioncomplete')).tcString)
  const signals = await lastUpdate(page)
  check(
    'F2',
    saved.purposeLegitimateInterests.includes(7) &&
      !saved.vendorLegitimateInterests.includes(755) &&
      saved.vendorConsents.includes(755) &&
      signals?.ad_storage === 'granted' &&
      signals.ad_user_data === 'denied' &&
      signals.ad_personalization === 'granted',
    `purpose 7's legitimate interest on, Google's objected to: ad_user_data ${signals?.ad_user_data}, ad_storage ${signals?.ad_storage}, ad_personalization ${signals?.ad_personalization}`
  )
  await context.close()
}

// ---------------------------------------------------------------------------
// New vendor lists from IAB: republished, current or penultimate, deleted vendors

async function newVendorLists(
  install: Install,
  owner: BrowserContext,
  returning: BrowserContext,
  projects: Project[]
): Promise<void> {
  const [blog] = projects
  if (!blog) return
  let previous = await liveConfig(install, blog.key)
  // The returning visitor's string is from GVL 172: kept on 173, outside the window on 174 with no vendor deleted,
  // and after their new choice on 174 dropped again on 175 for the deleted vendor 8.
  for (const change of [
    { version: 173, deleted: [], kept: true },
    { version: 174, deleted: [], kept: false },
    { version: 175, deleted: [8], kept: false },
  ]) {
    iab.version = change.version
    iab.deleted = change.deleted
    await artisan(install, ['cache:forget', 'tcf:vendor-list-fresh-until'])
    const output = await artisan(install, ['tcf:sync'])
    const configs = await Promise.all(projects.map((project) => liveConfig(install, project.key)))
    check(
      'CC tech 6, 7 (A13)',
      output.includes(`Stored Global Vendor List version ${change.version}`) &&
        output.includes(`Republished ${projects.length} TCF projects`) &&
        configs.every((config) => config.tcf?.gvlVersion === change.version),
      `GVL ${change.version} republishes both TCF projects at once with it`
    )
    const page = await adminPage(owner, install)
    const history = await query<{ system: string | null; configVersion: number }[]>(
      page,
      'projects.publications',
      { projectId: blog.id }
    )
    await page.close()
    const live = configs[0]
    check(
      'A13, A15',
      history[0]?.system === 'vendor-list' &&
        live?.scopeVersion === previous.scopeVersion &&
        live.version === previous.version + 1,
      `GVL ${change.version} is a system publication in the history, version ${live?.version}, without a new scope: nobody is asked again for the list alone`
    )
    previous = live ?? previous

    const visit = await returning.newPage()
    await visit.goto(site('blog-tcf.localhost'))
    await visit.waitForTimeout(700)
    const [ping] = await call<PingReturn>(visit, 'ping')
    const stored = await visit.evaluate(() => localStorage.getItem('crumb-tcf'))
    const asked = (await banner(visit).count()) > 0 && (await banner(visit).isVisible())
    if (change.kept) {
      const kept = await tcData(visit)
      check(
        'CC tech 7 (A13)',
        !asked &&
          ping.gvlVersion === change.version &&
          decoded(kept.tcString).vendorListVersion === change.version - 1,
        `a returning visitor keeps their GVL ${change.version - 1} string, the penultimate, while the CMP uses ${change.version}`
      )
    } else if (change.deleted.length === 0) {
      const served = decoded((await tcData(visit)).tcString)
      check(
        'CC tech 7 (A13)',
        asked &&
          ping.gvlVersion === change.version &&
          decoded(stored?.split('~')[0] ?? '').vendorListVersion === change.version - 2 &&
          served.vendorListVersion === change.version &&
          served.vendorConsents.length === 0,
        `a returning visitor whose string is from GVL ${change.version - 2}, before the penultimate, is asked again, and the CMP serves a GVL ${served.vendorListVersion} string without consents instead`
      )
      await banner(visit).getByRole('button', { name: 'Accept all' }).click()
      await visit.waitForFunction((old) => localStorage.getItem('crumb-tcf') !== old, stored)
      const fresh = await tcData(visit)
      const model = stringChecks(`GVL ${change.version}`, fresh.tcString)
      check(
        'CC tech 7 (A13)',
        model.vendorListVersion === change.version && same(model.vendorConsents, VENDORS),
        `the new Accept all writes a GVL ${model.vendorListVersion} string`
      )
    } else {
      check(
        'CC tech 12 (A12)',
        asked,
        `vendor ${change.deleted.join(', ')} left the list: the returning visitor, whose string has signals for it, is asked again`
      )
      await banner(visit).getByRole('button', { name: 'Accept all' }).click()
      await visit.waitForFunction((old) => localStorage.getItem('crumb-tcf') !== old, stored)
      const fresh = await tcData(visit)
      const model = stringChecks(`GVL ${change.version}`, fresh.tcString)
      check(
        'CC tech 12, 3 (A12)',
        !model.vendorConsents.includes(8) &&
          !model.vendorsDisclosed.includes(8) &&
          same(model.vendorConsents, [21, 755]),
        `the new Accept all has no signal for the deleted vendor 8 and consents to ${model.vendorConsents.join(', ')}`
      )
    }
    await visit.close()
  }
}

// ---------------------------------------------------------------------------
// IAB's CMP Validator, the Chrome extension

async function validator(browser: Browser): Promise<void> {
  // A staging install synced from IAB's and Google's real lists, as the Validator compares with them.
  const staging = await boot('staging', {})
  const output = await artisan(staging, ['tcf:sync'])
  const version = Number(output.match(/Stored Global Vendor List version (\d+)/)?.[1] ?? 0)
  const owner = await signedIn(browser, staging, 'owner')
  const client = await signedIn(browser, staging, 'client')
  const page = await adminPage(owner, staging)
  const clientId = await demoClient(page)
  let project = await mutate<Project>(page, 'projects.create', {
    clientId,
    name: 'TCF staging',
    domains: ['staging-tcf.localhost'],
    defaultLocale: 'en',
  })
  project = await mutate<Project>(page, 'projects.update', {
    id: project.id,
    version: project.version,
    name: 'TCF staging',
    domains: ['staging-tcf.localhost'],
    defaultLocale: 'en',
    locales: ['en'],
    privacyPolicyUrl: site('staging-tcf.localhost', '/post'),
  })
  project = await tcfLook(page, project)
  const listed = await query<{ id: number }[]>(page, 'tcfSettings.vendors', {
    projectId: project.id,
  }).catch(() => [])
  const vendors = [755, 21, 52].filter(
    (id) => !listed.length || listed.some((vendor) => vendor.id === id)
  )
  await mutate(page, 'tcfSettings.update', {
    projectId: project.id,
    version: 0,
    enabled: true,
    vendors,
    publisherCountryCode: 'AT',
    services: [],
    requireConsentPurposes: RESTRICTED,
  })
  await page.close()
  await publish(staging, owner, client, project.id, 1)
  hosts.set('staging-tcf.localhost', { publishRoot: staging.publishRoot, key: project.key })

  const extension = await validatorExtension()
  const profile = join(work, 'validator-profile')
  const context = await chromium.launchPersistentContext(profile, {
    ...(process.env.CRUMB_VALIDATOR_BROWSER
      ? { executablePath: process.env.CRUMB_VALIDATOR_BROWSER }
      : { channel: 'chromium' }),
    headless: true,
    viewport: { width: 1400, height: 1000 },
    args: [`--disable-extensions-except=${extension.dir}`, `--load-extension=${extension.dir}`],
  })
  try {
    const worker =
      context.serviceWorkers()[0] ??
      (await context.waitForEvent('serviceworker', { timeout: 15_000 }))
    const id = new URL(worker.url()).host
    const visit = await context.newPage()
    await visit.goto(site('staging-tcf.localhost'))
    // The guide's main run: a first visit, the default settings accepted, then the Validator.
    await banner(visit).getByRole('button', { name: 'Accept all' }).click()
    await visit.waitForFunction(() => !!localStorage.getItem('crumb-tcf'))
    // What a click on the toolbar icon runs (background.js): the Validator's own page in an iframe over the site.
    await visit.evaluate((id) => {
      const frame = document.createElement('iframe')
      frame.src = `chrome-extension://${id}/index.html`
      frame.id = 'iframe-cmp-validator'
      frame.style.cssText =
        'position:fixed;right:0;top:0;border:none;width:603px;height:100%;z-index:9999999999'
      document.body.appendChild(frame)
    }, id)
    const frame = await waitForFrame(visit, `chrome-extension://${id}/index.html`)
    await frame.getByText('Technical Compliance Checks', { exact: true }).last().click()
    await frame.locator('.content-question').first().waitFor()
    await visit.waitForTimeout(3000)
    const summary = await frame.locator('body').innerText()
    const icons: Record<string, string> = {}
    for (const [file, result] of [
      ['automated-check.png', 'pass'],
      ['automated-decline.png', 'fail'],
    ] as const) {
      icons[
        `data:image/png;base64,${Buffer.from(await Bun.file(join(extension.dir, 'src/images', file)).arrayBuffer()).toString('base64')}`
      ] = result
    }
    const rows = await frame.locator('.content-question').evaluateAll((rows) =>
      rows
        .map((row) => ({
          number: Number(row.querySelector('span')?.textContent),
          text: row.querySelectorAll('span')[1]?.textContent?.trim() ?? '',
          manual: !!row.querySelector('[id^=accept_]'),
          section: row.querySelector('[id^=accept_]')?.id.replace(/^accept_|_\d+$/g, '') ?? '',
          icons: Array.from(row.querySelectorAll('img'), (img) => img.getAttribute('src') ?? ''),
        }))
        .filter((row) => row.number > 0)
    )
    const technical = rows.slice(0, 13).map((row) => ({
      check: `CC tech ${row.number}`,
      text: row.text,
      result: row.manual
        ? 'manual'
        : (row.icons.map((src) => icons[src]).find(Boolean) ?? 'not run'),
    }))
    const policy = rows
      .slice(13, 45)
      .map((row) => ({ check: `CC pol ${row.number}`, text: row.text, result: 'manual' }))
    console.log(
      `\nIAB CMP Validator ${extension.version} on ${site('staging-tcf.localhost')} (GVL ${version}, CMP ID ${CMP_ID}):`
    )
    for (const row of technical)
      console.log(
        `  ${row.result === 'pass' ? '✓' : row.result === 'fail' ? '✗' : '–'} ${row.check}: ${row.text} (${row.result})`
      )
    console.log(
      `  – CC pol 1 to 32: manual in the Validator (${policy.length} checks), answered by the lines above`
    )
    const out = join(root, 'evidence/tcf-certification')
    await mkdir(out, { recursive: true })
    await Bun.write(
      join(out, 'validator.json'),
      `${JSON.stringify({ validator: extension.version, ranAt: new Date().toISOString(), gvlVersion: version, cmpId: CMP_ID, summary: summary.split('\n').filter(Boolean).slice(0, summary.split('\n').filter(Boolean).indexOf('Technical Compliance Checks')), technical, policy }, null, 2)}\n`
    )
    await visit.screenshot({ path: join(out, 'validator.png') })
    // The Validator compares with IAB's CMP list, which has no test ID: tech 5 fails until the operator registers.
    for (const row of technical.filter((row) => row.result !== 'manual')) {
      if (row.check === 'CC tech 5')
        manual(
          'Validator CC tech 5',
          `the Validator does not find CMP ID ${CMP_ID} on IAB's CMP list (${row.result}): it needs a registered CMP ID`
        )
      else
        check(
          `Validator ${row.check}`,
          row.result === 'pass',
          `IAB's CMP Validator ${extension.version}: ${row.text}`
        )
    }
  } finally {
    await context.close()
  }
}

/** The CMP Validator from the Chrome Web Store's public download endpoint, unpacked from its CRX3 file. */
async function validatorExtension(): Promise<{ dir: string; version: string }> {
  const id = 'ffhhjklgcfabkpholngojpkijlafjooc'
  const response = await fetch(
    `https://clients2.google.com/service/update2/crx?response=redirect&prodversion=140.0&acceptformat=crx2,crx3&x=id%3D${id}%26uc`
  )
  const crx = new Uint8Array(await response.arrayBuffer())
  // CRX3: "Cr24", the format version, the header's length, the header, then the zip.
  if (!response.ok || new TextDecoder().decode(crx.slice(0, 4)) !== 'Cr24')
    throw new Error(`the Chrome Web Store sent no CRX for ${id} (${response.status})`)
  const headerLength = new DataView(crx.buffer).getUint32(8, true)
  const dir = join(work, 'cmp-validator')
  await mkdir(dir, { recursive: true })
  const zip = join(work, 'cmp-validator.zip')
  await Bun.write(zip, crx.slice(12 + headerLength))
  await run(process.env as Record<string, string>, ['unzip', '-q', '-o', zip, '-d', dir])
  const manifest: { version: string } = await Bun.file(join(dir, 'manifest.json')).json()
  return { dir, version: manifest.version }
}

async function waitForFrame(page: Page, url: string) {
  for (let i = 0; i < 100; i++) {
    const frame = page.frames().find((frame) => frame.url() === url)
    if (frame) return frame
    await page.waitForTimeout(100)
  }
  throw new Error(`no frame ${url}`)
}

// ---------------------------------------------------------------------------
// The static host, the fixture sites and the fake IAB

function serveSite() {
  const types: Record<string, string> = {
    js: 'text/javascript; charset=utf-8',
    json: 'application/json; charset=utf-8',
    html: 'text/html; charset=utf-8',
  }
  const withPorts = (body: string) =>
    body.replace(/(\/\/[a-z0-9.-]+\.localhost)\//g, `$1:${SITE_PORT}/`)
  return Bun.serve({
    hostname: '127.0.0.1',
    port: SITE_PORT,
    async fetch(request) {
      const url = new URL(request.url)
      if (url.hostname === '127.0.0.1' && url.pathname.startsWith('/iab/'))
        return iabResponse(url.pathname.slice('/iab'.length))

      const publishRoot = crumbRoots.get(url.hostname)
      if (publishRoot) {
        // The headers public/crumb/.htaccess sets on a shared host.
        const file = Bun.file(join(publishRoot, normalize(url.pathname).replace(/^\/+/, '')))
        if (!(await file.exists())) return new Response('not found', { status: 404 })
        const name = url.pathname.split('/').pop() ?? ''
        const headers = new Headers({
          'content-type': types[name.split('.').pop() ?? ''] ?? 'application/octet-stream',
        })
        headers.set(
          'cache-control',
          /^p_[a-z0-9]+\.js$/.test(name)
            ? 'public, max-age=300, stale-while-revalidate=86400'
            : 'public, max-age=31536000, immutable'
        )
        if (name.endsWith('.json')) headers.set('access-control-allow-origin', '*')
        return new Response(file, { headers })
      }

      const project = hosts.get(url.hostname)
      const dir = project
        ? join(paths.fixtures, 'sites/blog')
        : join(paths.fixtures, 'vendors', url.hostname)
      const relative = normalize(url.pathname).replace(/^\/+/, '')
      for (const candidate of [relative, `${relative}.html`, join(relative, 'index.html')]) {
        const file = Bun.file(join(dir, candidate))
        if (!candidate.includes('_headers') && (await file.exists()) && file.size > 0) {
          let body = withPorts(
            (await file.text()).replaceAll('{{project}}', project?.key ?? 'none')
          )
          // The staging install publishes to its own crumb host.
          if (project && project.publishRoot !== crumbRoots.get('crumb.localhost'))
            body = body.replaceAll('//crumb.localhost:', '//crumb-staging.localhost:')
          return new Response(body, { headers: { 'content-type': file.type } })
        }
      }
      return new Response('not found', { status: 404 })
    },
  })
}

/** IAB's and Google's lists as the harness plays them: the fixture GVL at the version and with the deletions of `iab`. */
async function iabResponse(path: string): Promise<Response> {
  if (path === '/v3/vendor-list.json') {
    iab.gvlRequests++
    const vendors = Object.fromEntries(
      Object.entries(fixtureGvl.vendors).map(([id, vendor]) => [
        id,
        iab.deleted.includes(Number(id))
          ? { ...vendor, deletedDate: '2026-11-20T00:00:00Z' }
          : vendor,
      ])
    )
    return Response.json(
      {
        ...fixtureGvl,
        vendorListVersion: iab.version,
        lastUpdated: new Date().toISOString(),
        vendors,
      },
      { headers: { 'cache-control': 'public, max-age=3600' } }
    )
  }
  const files: Record<string, string> = {
    '/v3/purposes-de.json': join(paths.fixtures, 'tcf/purposes-de.json'),
    '/cmp-list.json': join(root, 'tests/Fixtures/tcf/cmp-list.json'),
    '/additional-consent-providers.csv': join(
      root,
      'tests/Fixtures/tcf/additional-consent-providers.csv'
    ),
  }
  const file = files[path]
  return file
    ? new Response(Bun.file(file), { headers: { 'cache-control': 'max-age=604800' } })
    : new Response('not found', { status: 404 })
}

// ---------------------------------------------------------------------------
// Processes

async function artisan(install: Install, command: string[]): Promise<string> {
  return run(install.env, ['php', 'artisan', ...command])
}

/** Runs a command in the repository and answers its output; fails on a non-zero exit. */
async function run(env: Record<string, string>, command: string[]): Promise<string> {
  const child: ChildProcess = spawn(command[0] ?? '', command.slice(1), {
    cwd: root,
    env,
    stdio: ['ignore', 'pipe', 'pipe'],
  })
  let output = ''
  child.stdout?.on('data', (chunk) => (output += chunk))
  child.stderr?.on('data', (chunk) => (output += chunk))
  const code = await new Promise<number | null>((resolve) => child.on('exit', resolve))
  if (code !== 0 && command[2] !== 'tcf:sync')
    throw new Error(`${command.join(' ')} exited with ${code}: ${output}`)
  return output
}

async function waitFor(url: string): Promise<void> {
  for (let i = 0; i < 100; i++) {
    const ok = await fetch(url)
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

// ---------------------------------------------------------------------------
// The run

try {
  const main = await boot('main', {
    CRUMB_TCF_GVL_URL: `${iabBase}/v3`,
    CRUMB_TCF_CMP_LIST_URL: `${iabBase}/cmp-list.json`,
    CRUMB_TCF_ATP_URL: `${iabBase}/additional-consent-providers.csv`,
  })
  browser = await chromium.launch()

  await syncLists(main)
  const owner = await signedIn(browser, main, 'owner')
  const client = await signedIn(browser, main, 'client')
  const blog = await setUpBlog(main, owner)
  await publish(main, owner, client, blog.id, 1)
  const group = await setUpGroup(main, owner)
  await publish(main, owner, client, group.id, 1)
  hosts.set('blog-tcf.localhost', { publishRoot: main.publishRoot, key: blog.key })
  hosts.set('news.shared.localhost', { publishRoot: main.publishRoot, key: group.key })
  hosts.set('tv.shared.localhost', { publishRoot: main.publishRoot, key: group.key })
  await validatePublished(main)

  const texts = await localeFile(main, blog.key, 'en')
  await firstVisit(browser, main, texts)
  await settingsLayer(browser, texts)
  await choices(browser, main)
  const returning = await returningVisitor(browser)
  await reconsent(browser)
  await sharedConsent(browser, main, group.key)
  await googleObjection(browser, main, group.key)
  await newVendorLists(main, owner, returning, [blog, group])
  await returning.close()

  if (runValidator) await validator(browser)
} finally {
  await browser?.close()
  server.stop(true)
  for (const install of installs) install.stop()
  await rm(work, { recursive: true, force: true })
}

const failed = results.filter((result) => result.result === 'fail')
const open = results.filter((result) => result.result === 'manual')
console.log(
  failed.length
    ? `\n✗ ${failed.length} check(s) failed: ${failed.map((result) => result.id).join(', ')}`
    : `\n✓ ${results.length - open.length} checks passed, ${open.length} left to a person or IAB`
)
process.exit(failed.length ? 1 : 0)
