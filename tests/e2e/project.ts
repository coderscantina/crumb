/**
 * End to end: the project workspace, from a new project to a live banner.
 *
 *   bun run build && bun tests/e2e/project.ts [--screenshots]
 *
 * Boots the app in shared-host mode on SQLite with the dev seed, the demo
 * data (database/seeders/DemoSeeder.php) and tests/e2e/project-seed.php,
 * which gives one project services, findings and a vendor list. It then
 * works a project the way a person does: adds Google Analytics, the Meta
 * pixel and YouTube from the catalogue by keyboard, reviews and publishes,
 * changes the look and the texts, sets a policy, turns scan findings into a
 * service, approves as the client's person, and meets a colleague's edit.
 * With --screenshots, every section is shot at 360, 768 and 1280 px in
 * light and dark into evidence/ux/project/, with the dialogs.
 */
import { type ChildProcess, spawn } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { mkdir, mkdtemp, rm } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join } from 'node:path'

import { type Browser, type BrowserContext, chromium, type Page } from 'playwright'

const root = new URL('../../', import.meta.url).pathname
const shots = process.argv.includes('--screenshots')
const APP_PORT = await freePort()
const app = `http://127.0.0.1:${APP_PORT}`
const SECTIONS = [
  'overview',
  'services',
  'scripts',
  'texts',
  'theme',
  'policy',
  'tcf',
  'scans',
  'consent',
  'settings',
] as const

const work = await mkdtemp(join(tmpdir(), 'crumb-e2e-project-'))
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
  CRUMB_TCF_CMP_ID: '4095',
  // One worker: SQLite without a busy timeout fails a write that meets another.
  PHP_CLI_SERVER_WORKERS: '1',
  DEMO_RECORDS: '6000',
  DEMO_DAYS: '120',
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
await run(['php', 'artisan', 'tinker', `--execute=require '${root}tests/e2e/project-seed.php';`])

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
  const projects = await projectIds(page)
  const draft = `${app}/projects/${projects['Sommer Kinderpraxis']}`
  const shop = `${app}/projects/${projects['Nordlicht Shop']}`
  const magazine = `${app}/projects/${projects['Alpenrad Magazin']}`

  // A new project: the overview says where it stands and what comes first.
  await page.goto(draft)
  const status = page.locator('[data-publish-state]')
  await status.getByText('Not published yet').waitFor()
  const steps = page.locator('[data-next-steps]')
  await steps.getByText('0 of 4 done').waitFor()
  await steps.getByRole('link', { name: 'Add services' }).waitFor()
  check(
    (await status.getAttribute('data-publish-state')) === 'draft' &&
      (await steps.locator('[data-step]').count()) === 4 &&
      (await steps.getByRole('link', { name: 'Add services' }).count()) === 1,
    'a new project says it is not published and leads to its first step'
  )
  check(
    (await page.locator('pre code').first().textContent())?.includes('/crumb/p_') === true &&
      (await page.getByText('<div data-crumb-cookies></div>').count()) === 1,
    'the overview has the crumb tag and the cookie information element to copy'
  )
  await page.getByRole('tab', { name: 'Shopify' }).click()
  check(
    await page.locator('[data-platform="shopify"]').getByText('layout/theme.liquid').isVisible(),
    'the install steps follow the platform that is picked'
  )

  // Google Analytics, the Meta pixel and YouTube, by keyboard alone.
  await steps.getByRole('link', { name: 'Add services' }).click()
  await page.waitForURL(`${draft}/services`)
  await page.locator('[data-add-service]').click()
  const dialog = page.getByRole('dialog')
  const search = dialog.getByRole('combobox', { name: /Search by name/ })
  await dialog.getByRole('option', { name: /^Google Analytics 4/ }).waitFor()
  const started = Date.now()

  await search.fill('_ga')
  await dialog.getByRole('option', { name: /^Google Analytics 4/ }).waitFor()
  check(
    (await dialog.getByRole('option').first().textContent())?.includes('Google Analytics 4') ===
      true,
    'the catalogue finds a service by one of its cookies'
  )
  await page.keyboard.press('Enter')
  const configure = page.locator('[data-service-configure]')
  await configure.waitFor()
  await page.keyboard.type('G-12')
  await page.keyboard.press('Enter')
  await configure.getByText('That is not a Measurement ID').waitFor()
  check(
    (await configure.locator('[data-placement-new]').textContent())?.trim() ===
      'Google Analytics 4' &&
      (await configure.getByText('_gid').count()) === 1 &&
      (await configure.getByText('*.google-analytics.com').count()) === 1,
    'a wrong ID is stopped in the form, beside the cookies, hosts and place in the banner'
  )
  await page.keyboard.type('34ABCD56')
  await page.keyboard.press('Enter')
  await dialog.getByText('Google Analytics 4 is added').waitFor()

  await page.keyboard.type('meta')
  await dialog.getByRole('option', { name: /^Meta Pixel/ }).waitFor()
  await page.keyboard.press('Enter')
  await configure.waitFor()
  await page.keyboard.type('1234567890123456')
  await page.keyboard.press('Enter')
  await dialog.getByText('Meta Pixel is added').waitFor()

  await page.keyboard.type('youtube')
  await dialog.getByRole('option', { name: /^YouTube(?! \(privacy)/ }).waitFor()
  await page.keyboard.press('Enter')
  await configure.waitFor()
  await page.keyboard.press('Enter')
  await dialog.getByText('YouTube is added').waitFor()
  const seconds = (Date.now() - started) / 1000

  check(
    (await dialog.getByRole('option', { name: /^Meta Pixel/ }).getAttribute('aria-disabled')) ===
      'true',
    'a service that is in the project shows as added in the catalogue'
  )
  await page.keyboard.press('Escape')
  await dialog.waitFor({ state: 'detached' })
  const service = (key: string) => page.locator(`[data-service="${key}"]`)
  await service('youtube').waitFor()
  check(
    (await page.locator('[data-category="analytics"] [data-service]').count()) === 1 &&
      (await page.locator('[data-category="marketing"] [data-service]').count()) === 2 &&
      (
        await service('google-analytics').locator('[data-loading="managed"]').textContent()
      )?.includes('G-1234ABCD56') === true &&
      (await service('meta-pixel').locator('[data-loading="managed"]').count()) === 1 &&
      (await service('youtube').locator('[data-loading="site"]').textContent())?.includes(
        'data-crumb="youtube"'
      ) === true,
    `three services added by keyboard in ${seconds.toFixed(1)} s: two tags crumb loads, one the site marks`
  )
  check(seconds < 60, 'a typical site is set up in under a minute')

  await page.goto(`${draft}/scripts`)
  await page.locator('[data-script="google-analytics"]').getByText('G-1234ABCD56').waitFor()
  await page.getByText('Loads once a visitor accepts Marketing').first().waitFor()
  check(
    (await page.locator('[data-script]').count()) === 2 &&
      (await page.getByText('Loads once a visitor accepts Marketing').count()) === 1,
    'the scripts section lists the two tags with the category they wait for'
  )

  // Publish as a moment: what goes live, then that it is live.
  await page.locator('[data-publish]').click()
  await dialog.getByText('3 services in 4 categories').waitFor()
  await dialog.getByRole('button', { name: 'Publish version 1' }).click()
  const result = page.locator('[data-publish-result]')
  await result.getByText('Version 1 is live').waitFor()
  check(
    (await result.locator('pre code').textContent())?.includes('/crumb/p_') === true,
    'the first publish is reviewed, confirmed as live and hands over the tag'
  )
  await result.getByRole('button', { name: 'Done' }).click()
  await dialog.waitFor({ state: 'detached' })
  check(
    await eventually(async () => (await page.locator('[data-publish]').count()) === 0),
    'with nothing left to publish the publish button is gone'
  )

  // The look: a preset shows in the real banner, saves with the keyboard, and waits to go live.
  await page.goto(`${draft}/theme`)
  const preview = page.frameLocator('iframe:not(.invisible)')
  const accept = preview.locator('[data-crumb-banner] .button').last()
  await accept.waitFor()
  const filled = await accept.evaluate((button) => getComputedStyle(button).backgroundColor)
  await page.locator('[data-preset="outline"]').click()
  await page.waitForFunction(
    (before) => {
      const frame = document.querySelector<HTMLIFrameElement>('iframe:not(.invisible)')
      const host = frame?.contentDocument?.querySelector('[data-crumb-banner]')
      const buttons = host?.shadowRoot?.querySelectorAll('.button')
      const last = buttons?.[buttons.length - 1]
      return last !== undefined && getComputedStyle(last).backgroundColor !== before
    },
    filled,
    { timeout: 10_000 }
  )
  const bar = page.locator('[data-dirty]')
  check(
    (await bar.getAttribute('data-dirty')) === 'true' &&
      (await bar.getByText('Unsaved changes').count()) === 1,
    'picking a look redraws the banner preview and the save bar says so'
  )
  // Typing in a field redraws the banner in place: at once, and without taking the focus, even by a modal.
  await page.locator('[data-layout="modal"]').click()
  const frame = await page.locator('iframe').elementHandle()
  await page.locator('#token-primary').pressSequentially('#0f6b5c')
  check(
    (await page.locator('#token-primary').inputValue()) === '#0f6b5c' &&
      (await accept.evaluate((button) => getComputedStyle(button).color)) === 'rgb(15, 107, 92)' &&
      (await frame?.evaluate((element) => element.isConnected)) === true,
    'a colour shows in the preview as it is typed, and the field keeps the focus'
  )
  await page.locator('#token-primary').fill('')
  // Editing the way back shows the page after the choice, with the real button; the layout goes back to the banner.
  await page.locator('[data-trigger-enabled]').click()
  const back = preview.locator('[data-crumb-button] .reopen')
  await page.locator('[data-trigger-place="edge-right"]').click()
  const placed = await back.getAttribute('data-position')
  await page.locator('[data-trigger-icon="cookie"]').click()
  const cookie = await back.locator('path[stroke-width="6"]').count()
  await back.click()
  const opened = await preview.locator('[data-crumb-banner] .settings[open]').count()
  await page.locator('[data-trigger-form="link"]').click()
  const linked = await preview.getByRole('link', { name: 'Cookie settings' }).count()
  await page.locator('[data-trigger-enabled]').click()
  check(
    placed === 'edge-right' &&
      cookie === 1 &&
      opened === 1 &&
      linked === 1 &&
      (await back.count()) === 0,
    'the preview shows the way back where it is put, as a button with the picked icon that opens the settings or as a link'
  )
  // Choices per service: off leaves the settings layer its categories only.
  const perService = page.getByRole('switch', { name: 'Choices per service' })
  const serviceSwitches = preview.locator('.settings .services [role="switch"]:not([hidden])')
  await perService.click()
  await preview.locator('.settings[open]').waitFor()
  const without = await eventually(async () => (await serviceSwitches.count()) === 0)
  await perService.click()
  check(
    without && (await eventually(async () => (await serviceSwitches.count()) === 3)),
    'turning off choices per service takes the switches of the three services out of the settings layer'
  )
  await page.getByRole('tab', { name: 'Banner' }).click()
  await page.locator('[data-layout="bar"]').click()
  await preview.locator('[data-crumb-banner] [data-layout="bar"]').waitFor()
  await page.keyboard.press('ControlOrMeta+s')
  await page.getByText('Theme saved').waitFor()
  await page.locator('[data-publish]').waitFor()
  check(
    (await bar.getAttribute('data-dirty')) === 'false' &&
      (await page.locator('[data-publish]').textContent())?.includes('2') === true,
    'Cmd+S saves the theme, and the two changes wait in the publish button'
  )

  // Texts: side by side, the shipped text stays visible, edits survive a language switch.
  await page.goto(`${draft}/settings`)
  await page.getByRole('checkbox', { name: 'English' }).check()
  await page.keyboard.press('ControlOrMeta+s')
  await page.getByText('Settings saved').waitFor()
  await page.goto(`${draft}/texts`)
  await page.getByRole('combobox', { name: 'Compare with' }).click()
  await page.getByRole('option', { name: 'English' }).click()
  const title = page.locator('[data-text="banner.title"]')
  await title.getByText('Privacy settings').waitFor()
  await page.getByLabel('Title', { exact: true }).fill('Cookies bei uns')
  check(
    (await title.getByText('Changed').count()) === 1 &&
      (await title.getByText('Datenschutz-Einstellungen').count()) === 1,
    'a changed text sits beside the other language, with the shipped text under it'
  )
  // The live preview beside the texts reads the language being edited, unsaved texts included.
  await preview.locator('[data-crumb-banner]').getByText('Cookies bei uns').waitFor()
  const links = page.locator('[data-text="banner.description"] [data-text-links] [data-text-link]')
  check(
    (await links.count()) === 1 &&
      (await links.first().textContent())?.includes('Datenschutzerklärung') === true,
    'beside the texts the banner preview shows the unsaved title, and the description names where its links go'
  )
  await page.getByRole('tab', { name: 'English' }).click()
  await page.getByLabel('Title', { exact: true }).fill('Cookies with us')
  await page.getByRole('tab', { name: 'German' }).click()
  check(
    (await page.getByLabel('Title', { exact: true }).inputValue()) === 'Cookies bei uns',
    'an edit is kept while another language is edited'
  )
  await page.getByRole('button', { name: 'Save texts' }).click()
  await page.locator('[data-dirty="false"]').waitFor()
  await page.reload()
  await page.getByRole('tab', { name: 'English' }).click()
  check(
    (await page.getByLabel('Title', { exact: true }).inputValue()) === 'Cookies with us',
    'both languages are saved with one save'
  )

  // Policy: opt-out names the regions that stay opt-in, and says what each visitor gets.
  await page.goto(`${draft}/policy`)
  await page.locator('[data-mode="opt-out"]').click()
  const summary = page.locator('[data-policy-summary]')
  await summary.locator('[data-summary="EEA"]').waitFor()
  check(
    (await page.locator('[data-region="EEA"]').getByRole('combobox').count()) === 0 &&
      (await summary.locator('[data-summary="EEA"]').getByText('Ask first').count()) === 1 &&
      (await summary.locator('[data-summary="default"]').getByText('Everywhere else').count()) ===
        1 &&
      (await summary.locator('[data-summary="unknown"]').count()) === 1,
    'opt-out keeps the EEA, the UK and Switzerland on ask first, and the summary says so'
  )
  await page.locator('[data-mode="opt-in"]').click()
  await page.getByLabel('Add a country or US state').fill('calif')
  await page.getByRole('option', { name: 'California (United States)' }).click()
  await summary.locator('[data-summary="US-CA"]').getByText('Global Privacy Control').waitFor()
  await page.getByRole('button', { name: 'Save policy' }).click()
  await page.getByText('Policy saved').waitFor()
  check(
    (await page.locator('[data-region]').count()) === 1 &&
      (await page.locator('[data-region="US-CA"]').count()) === 1,
    'a region is picked by name, and going back to opt-in drops the rules it no longer needs'
  )

  // The review lists every change in words and says who is asked again.
  await page.goto(draft)
  await status.getByText('changes are not live yet').waitFor()
  const waiting = (await status.innerText()).replace(/\s+/g, ' ')
  check(
    [
      'The layout changes from Box to Bar',
      'English is added as a language',
      '1 region follows another mode',
    ].every((line) => waiting.includes(line)),
    'the overview lists what is not live yet, in words'
  )
  await status.getByRole('button', { name: 'Review and publish' }).click()
  await dialog.getByText('Visitors keep their choice').waitFor()
  await dialog.getByRole('button', { name: 'Publish version 2' }).click()
  await result.getByText('Version 2 is live').waitFor()
  await result.getByRole('button', { name: 'Done' }).click()
  await page.locator('[data-publish-state="live"]').waitFor()
  check(true, 'a look, text and policy change publishes as version 2 without asking visitors again')

  // A second site for the same client starts from this one: everything but the policy, copied once.
  await page.goto(`${app}/projects`)
  await page.getByRole('button', { name: 'New project' }).click()
  const create = page.getByRole('dialog')
  await create.getByRole('combobox', { name: 'Client' }).click()
  await page.getByRole('option', { name: 'Praxis Dr. Sommer' }).click()
  await create.getByLabel('Name').fill('Sommer Zahnpraxis')
  await create.getByRole('combobox', { name: 'Start from' }).click()
  await page.getByRole('option', { name: 'Sommer Kinderpraxis' }).click()
  await create.locator('[data-copy="policy"]').click()
  await create.getByRole('button', { name: 'New project' }).click()
  await page.waitForURL(/\/projects\/[0-9a-z]{26}$/i)
  const copied = page.url()
  await status.getByText('Not published yet').waitFor()
  await page.goto(`${copied}/services`)
  await service('youtube').waitFor()
  const copiedServices = await page.locator('[data-service]').count()
  await page.goto(`${copied}/scripts`)
  await page.locator('[data-script="google-analytics"]').getByText('G-1234ABCD56').waitFor()
  const copiedScripts = await page.locator('[data-script]').count()
  await page.goto(`${copied}/theme`)
  await page.locator('[data-layout="bar"][aria-pressed="true"]').waitFor()
  await page.goto(`${copied}/policy`)
  await page.locator('[data-mode="opt-in"]').waitFor()
  const copiedRegions = await page.locator('[data-region]').count()
  await page.goto(`${copied}/texts`)
  check(
    copiedServices === 3 &&
      copiedScripts === 2 &&
      copiedRegions === 0 &&
      (await page.getByLabel('Title', { exact: true }).inputValue()) === 'Cookies bei uns',
    'a new project copies the services, scripts, look and texts it was given, and not the policy, into a draft'
  )

  // A colleague saves the same setting first: the form says so and nothing is lost silently.
  await page.goto(`${draft}/settings`)
  await page.getByLabel('Name').fill('Kinderpraxis Sommer')
  const other = await owner.newPage()
  await other.goto(`${draft}/settings`)
  await other.getByLabel('Name').fill('Sommer Kids')
  await other.getByRole('button', { name: 'Save', exact: true }).click()
  await other.getByText('Settings saved').waitFor()
  await other.close()
  await page.getByRole('button', { name: /^Save/ }).click()
  await page.getByText('Someone else changed 1 of the settings you edited').waitFor()
  check(
    (await page.getByLabel('Name').inputValue()) === 'Kinderpraxis Sommer',
    'a save that meets a colleague’s edit is held, with both versions on offer'
  )
  await page.getByRole('button', { name: 'Save mine' }).click()
  await page.getByText('Settings saved').waitFor()
  await page.locator('[data-dirty="false"]').waitFor()
  check(
    (await page.getByLabel('Name').inputValue()) === 'Kinderpraxis Sommer',
    'saving again keeps the person’s own version'
  )

  // Scan findings turn into a service in one step.
  await page.goto(`${shop}/scans`)
  await page.getByText('2 things set before consent').first().waitFor()
  const known = page.locator('[data-add-known]')
  check(
    (await eventually(async () => (await known.count()) === 3)) &&
      (await known.first().textContent())?.trim() === 'Add Hotjar',
    'findings that belong to a catalogue service offer to add that service'
  )
  await known.first().click()
  // Its request before consent stays a violation: the site still loads it unblocked.
  await page.getByText('Hotjar runs before consent').waitFor()
  check(
    (await page.getByRole('button', { name: 'Add Hotjar' }).count()) === 0 &&
      (await page.getByText('2 things set before consent').count()) >= 1 &&
      (await page.getByText('Covered by a service (5)').count()) === 1,
    'one click adds Hotjar: its cookie is covered, and its early request now names the service'
  )
  await page.goto(shop)
  await page.locator('[data-scan="bad"]').waitFor()
  check(
    (await page.locator('[data-install="good"]').count()) === 1 &&
      (await status.getByText('Hotjar is added to Analytics').count()) === 1,
    'the overview shows the install check per domain, the scan and the new service waiting'
  )

  // TCF off: the status and what turning it on needs, no form until it is set up.
  await page.goto(`${shop}/tcf`)
  const off = page.locator('[data-tcf-off]')
  await off.waitFor()
  check(
    (await off.locator('[data-need="cmp"][data-done="true"]').count()) === 1 &&
      (await off.locator('[data-need="country"][data-done="false"]').count()) === 1 &&
      (await off.locator('[data-tcf-status]').count()) === 1 &&
      (await page.locator('[data-tcf-vendors]').count()) === 0,
    'TCF off shows the status and what it needs instead of the setup form'
  )
  const setUp = page.getByRole('button', { name: 'Set up TCF' })

  // TCF: the vendor list opens on the suggestions, is searched, and a selection is kept.
  await setUp.click()
  const vendors = page.locator('[data-tcf-vendors]')
  await vendors.getByText('0 of 6 selected').waitFor()
  await vendors.getByRole('searchbox').fill('trade')
  await vendors.getByRole('checkbox').check()
  await vendors.getByText('1 of 6 selected').waitFor()
  check(
    (await vendors.getByRole('checkbox').count()) === 1,
    'the vendor list narrows to the search and counts the selection'
  )
  await page.getByRole('button', { name: 'Discard' }).click()
  await off.waitFor()
  await setUp.click()
  await vendors.getByText('0 of 6 selected').waitFor()

  // TCF on: suggestions lead unticked, restrictions, ad tech providers and the way back to the settings.
  const first = vendors.locator('[data-pick]').first()
  await vendors
    .getByText(/^Suggested for/)
    .first()
    .waitFor()
  check(
    (await first.getAttribute('data-pick')) === '755' &&
      (await first.getByText(/^Suggested for .*Google Analytics/).count()) === 1 &&
      !(await first.getByRole('checkbox').isChecked()) &&
      (await vendors.getByRole('checkbox', { checked: true }).count()) === 0,
    'the TCF tab offers Google first, for the project’s Google service, and selects nothing'
  )
  check(
    (await vendors.locator('[data-pick]').count()) < 6 &&
      (await vendors.locator('[data-pick-rest]').count()) === 1,
    'the vendor list opens on the suggestions, with a search for the rest'
  )
  await page.getByLabel("Publisher's country").fill('Austria')
  await page.getByRole('option', { name: 'Austria', exact: true }).click()
  await first.getByRole('checkbox').check()
  await page.locator('[data-tcf-restrictions] [data-purpose="2"]').getByRole('switch').click()
  const atps = page.locator('[data-tcf-atps]')
  await atps.getByRole('searchbox').fill('adpred')
  await atps.getByRole('checkbox').check()
  await page.locator('[data-tcf-resurface]').getByRole('switch').click()
  await page.getByRole('button', { name: 'Save TCF settings' }).click()
  await page.locator('[data-dirty="false"]').first().waitFor()
  await page.reload()
  await vendors.getByText('1 of 6 selected').waitFor()
  const tcfStatus = page.locator('[data-tcf-status]')
  const kept = {
    vendor: await vendors.locator('[data-pick="755"]').getByRole('checkbox').isChecked(),
    purpose2: await page
      .locator('[data-tcf-restrictions] [data-purpose="2"] [role="switch"]')
      .isChecked(),
    purpose7: await page
      .locator('[data-tcf-restrictions] [data-purpose="7"] [role="switch"]')
      .isChecked(),
    atps: await shown(atps.getByText('1 of 3 selected')),
    resurface: await page.locator('[data-tcf-resurface] [role="switch"]').isChecked(),
  }
  check(
    kept.vendor && kept.purpose2 && !kept.purpose7 && kept.atps && kept.resurface,
    'TCF keeps the picked vendor, one publisher restriction, one ad tech provider and the confirmed way back'
  )
  check(
    (await tcfStatus.locator('[data-status="cmp"]').getByText('4095').count()) === 1 &&
      (await tcfStatus.locator('[data-status="cmp"]').getAttribute('data-tone')) === 'warn' &&
      (await tcfStatus.locator('[data-status="gvl"]').getByText('Version 172').count()) === 1 &&
      (await tcfStatus.locator('[data-status="suspended"]').count()) === 0,
    'the status panel names the vendor list, the test CMP ID as a warning and no suspension'
  )

  // AdSense from the catalogue, the site's own tag: it runs governed by TCF on this TCF project.
  await page.goto(`${shop}/services`)
  await page.locator('[data-add-service]').click()
  await dialog.getByRole('combobox', { name: /Search by name/ }).fill('adsense')
  await dialog.getByRole('option', { name: /^Google AdSense/ }).click()
  await dialog.getByRole('switch', { name: /Let crumb load the tag/ }).click()
  await dialog.getByRole('button', { name: /^Add/ }).last().click()
  await dialog.getByText('Google AdSense is added').waitFor()
  await page.keyboard.press('Escape')
  const adsense = page.locator('[data-service="google-adsense"]')
  await adsense.locator('[data-load="tcf"]').waitFor()
  await adsense.getByLabel('Edit service: Google AdSense').click()
  const load = page.locator('[data-service-load]')
  check(
    (await load.locator('[data-load="tcf"] [role="radio"]').getAttribute('aria-checked')) ===
      'true' &&
      (await page.locator('[data-service="meta-pixel"]').locator('[data-load="tcf"]').count()) ===
        0,
    'an ad tag added from the catalogue loads after any choice, governed by TCF, and says so'
  )
  await page.keyboard.press('Escape')
  await page.goto(`${shop}/tcf`)
  check(
    await shown(
      page.locator('[data-tcf-service="google-adsense"]').getByText('Google Advertising Products')
    ),
    'the catalogue links the new service to its TCF vendor'
  )

  // Policy: the re-ask after an accept, capped for TCF, and advanced Consent Mode explained.
  await page.goto(`${shop}/policy`)
  const reaccept = page.locator('[data-policy-accept]')
  await reaccept.getByText('12 months (default)').waitFor()
  check(
    (await shown(page.locator('[data-policy-accept-tcf]'))) &&
      (await page
        .locator('[data-consent-mode="advanced"]')
        .getByText('never turns on url_passthrough')
        .count()) === 1,
    'the policy offers the re-ask after an accept, says TCF caps it, and explains advanced Consent Mode'
  )
  await reaccept.getByRole('combobox').click()
  await page.getByRole('option', { name: '13 months' }).click()
  await page.locator('[data-consent-mode="advanced"]').click()
  await page.getByRole('button', { name: 'Save policy' }).click()
  await page.getByText('Policy saved').waitFor()
  await page.reload()
  await reaccept.getByRole('combobox').getByText('13 months').waitFor()
  check(
    (await page
      .locator('[data-consent-mode="advanced"] [role="radio"]')
      .getAttribute('aria-checked')) === 'true',
    'thirteen months and advanced Consent Mode are kept'
  )

  // Consent shared across subdomains: a TCF project needs the page about the group of sites.
  await page.goto(`${shop}/settings`)
  await page.getByLabel('Shared consent domain').fill('nordlicht-outdoor.example')
  const group = page.getByLabel('Page about the group of sites')
  await group.waitFor()
  await page.getByRole('button', { name: 'Save', exact: true }).click()
  check(
    (await group.evaluate((input: HTMLInputElement) => input.validity.valueMissing)) &&
      (await page.getByText('Required for TCF.', { exact: false }).count()) === 1,
    'sharing consent asks for the page about the group of sites, and a TCF project cannot save without it'
  )
  await group.fill('https://nordlicht-outdoor.example/unsere-seiten')
  await page.getByRole('button', { name: 'Save', exact: true }).click()
  await page.getByText('Settings saved').waitFor()

  // The review names what blocks the TCF publish and leads to the section that fixes it.
  await page.goto(shop)
  await page.getByRole('button', { name: 'Review and publish' }).first().click()
  const blocked = page.getByRole('dialog')
  const fixes = blocked.locator('[data-problem-link]')
  await fixes.first().waitFor()
  const sections = await fixes.evaluateAll((links) =>
    links.map((link) => link.getAttribute('data-problem-link'))
  )
  check(
    sections.length > 0 && sections.every((section) => section === 'theme'),
    `the TCF banner rules left link to the theme, which fixes them (${sections.join(', ')})`
  )
  const blockedLabel = (await blocked.locator('[data-publish-blocked]').textContent())?.trim()
  check(
    blockedLabel ===
      `Fix ${sections.length} ${sections.length === 1 ? 'issue' : 'issues'} to publish`,
    `a blocked publish says on its button how many issues are left (${blockedLabel})`
  )
  await fixes.first().click()
  await page.waitForURL(`${shop}/theme`)

  // The client's person sees what is asked of them, and approves.
  const agencyPage = await owner.newPage()
  await agencyPage.goto(`${magazine}/settings`)
  await agencyPage.getByLabel('Imprint').fill('https://magazin.alpenrad.example/kontakt')
  await agencyPage.getByRole('button', { name: 'Save', exact: true }).click()
  await agencyPage.getByText('Settings saved').waitFor()
  await agencyPage.goto(magazine)
  await agencyPage.getByText('The project changed after the request').waitFor()
  await agencyPage.getByRole('button', { name: 'Ask again' }).click()
  await agencyPage
    .getByRole('dialog')
    .getByRole('button', { name: 'Ask the client to approve' })
    .click()
  await agencyPage.locator('[data-publish-result]').getByText('Sent to Demo client').waitFor()
  await agencyPage.close()

  const client = await signedIn(browser, 'client')
  const approving = await client.newPage()
  await drainQueue()
  await approving.goto(`${app}/notifications`)
  await approving.getByText('Approve version 2 of Alpenrad Magazin').first().click()
  await approving.waitForURL(magazine)
  check(true, 'the client’s person is asked in their inbox, which leads to the overview')
  await approving.goto(`${magazine}/services`)
  await approving.getByRole('link', { name: 'Review the request' }).click()
  const request = approving.locator('[data-publish-state="pending"]')
  await request.getByText('asks you to approve version 2').waitFor()
  check(
    (await request
      .getByText('The privacy policy, imprint or group of sites link changes')
      .count()) === 1 && (await approving.locator('[data-add-service]').count()) === 0,
    'the client’s person is led to the request and reads what it changes'
  )
  await request
    .locator('li', { hasText: 'The privacy policy, imprint or group of sites link changes' })
    .getByText('Show before and after')
    .click()
  check(
    await request.getByText('https://magazin.alpenrad.example/kontakt').isVisible(),
    'a changed link opens to its old and new destination'
  )
  const install = approving.locator('section', { has: approving.locator('[data-install-toggle]') })
  const below =
    ((await install.boundingBox())?.y ?? 0) >
    ((await approving.locator('[data-publish-state]').boundingBox())?.y ?? Infinity)
  check(
    below &&
      (await approving.locator('[data-install-toggle]').getAttribute('aria-expanded')) ===
        'false' &&
      (await approving.locator('pre code').count()) === 0,
    'for the client’s person the install guide sits below the review, closed'
  )
  await approving.locator('[data-install-toggle]').click()
  check(
    (await approving.locator('pre code').first().textContent())?.includes('/crumb/p_') === true,
    'the install guide opens on request'
  )
  check(
    await request.evaluate((card) => {
      const order = [...card.querySelectorAll('h3, button')].map((node) => node.textContent?.trim())
      const changes = order.indexOf('What changes for visitors')
      return changes >= 0 && changes < order.indexOf('Approve and publish')
    }),
    'what changes for visitors comes before approving, on screen and by keyboard'
  )
  await request.getByRole('button', { name: 'Approve and publish' }).click()
  await approving.locator('[data-publish-state="live"]').getByText('Version 2').waitFor()
  check(true, 'their approval puts version 2 live')

  await drainQueue()
  const asker = await owner.newPage()
  await asker.goto(`${app}/notifications`)
  check(
    await shown(asker.getByText('Version 2 of Alpenrad Magazin is live').first()),
    'the agency hears that the client approved'
  )

  // An install that moved its consent endpoint: new files, nothing a visitor notices.
  await run([
    'php',
    'artisan',
    'tinker',
    `--execute=$p = App\\Models\\Publication::query()->withoutTeamScope()->where('project_id', '${projects['Alpenrad Magazin']}')->where('config_version', 2)->sole(); $c = $p->config; $c->endpoint = 'https://old.crumb.example/api/consent'; $p->config = $c; $p->save();`,
  ])
  await asker.goto(magazine)
  await asker.locator('[data-publish-state="changed"]').waitFor()
  await asker.getByRole('button', { name: 'Review and publish' }).click()
  const quiet = asker.getByRole('dialog')
  await quiet.locator('[data-review-skips-approval]').waitFor()
  await quiet.getByRole('button', { name: 'Publish version 3' }).click()
  await quiet.locator('[data-publish-result]').getByText('Version 3 is live').waitFor()
  check(true, 'a publish no visitor would notice goes live without the client’s approval')
  await quiet.getByRole('button', { name: 'Done' }).click()

  // Nothing to publish, but every visitor should be asked again.
  await asker.locator('[data-ask-visitors-again]').click()
  const asking = asker.getByRole('dialog')
  await asking.locator('[data-review-asks="yes"]').waitFor()
  await asking.getByRole('button', { name: 'Ask the client to approve' }).click()
  check(
    await shown(asking.getByText('Say why visitors are asked again.')),
    'asking every visitor again needs a reason'
  )
  await asking.getByLabel('Reason').fill('The banner named the wrong company.')
  for (const width of shots ? [360, 1280] : []) {
    await asker.setViewportSize({ width, height: 900 })
    await asker.waitForTimeout(300)
    await asker.screenshot({
      path: join(root, `evidence/ux/service-choices/ask-again-${width}.png`),
    })
  }
  await asking.getByRole('button', { name: 'Ask the client to approve' }).click()
  await asking.locator('[data-publish-result]').waitFor()
  await approving.goto(magazine)
  await approving
    .locator('[data-publish-state="pending"] [data-ask-again-reason]')
    .getByText('The banner named the wrong company.')
    .waitFor()
  await approving.getByRole('button', { name: 'Approve and publish' }).click()
  await approving.locator('[data-publish-state="live"]').getByText('Version 4').waitFor()
  await asker.goto(magazine)
  check(
    await shown(
      asker.getByText('Asked again: The banner named the wrong company.', { exact: true })
    ),
    'the client approves it with the reason in view, and the history keeps it'
  )
  await asker.close()

  await drainQueue()
  await approving.goto(`${app}/notifications`)
  check(
    await shown(approving.getByText('Version 3 of Alpenrad Magazin is live')),
    'and the client’s person reads about it in their inbox'
  )

  // The client's person declines the next request and says why.
  const again = await owner.newPage()
  await again.goto(`${magazine}/settings`)
  await again.getByLabel('Imprint').fill('https://magazin.alpenrad.example/impressum-neu')
  await again.getByRole('button', { name: 'Save', exact: true }).click()
  await again.getByText('Settings saved').waitFor()
  await again.locator('[data-publish]').click()
  await again.getByRole('dialog').getByRole('button', { name: 'Ask the client to approve' }).click()
  await again.locator('[data-publish-result]').waitFor()
  const reason = 'The imprint link is wrong. Please use /impressum.'
  await approving.goto(magazine)
  await approving.getByRole('button', { name: 'Decline', exact: true }).click()
  const declining = approving.getByRole('dialog')
  await declining.getByLabel('Reason (optional)').fill(reason)
  await declining.getByRole('button', { name: 'Decline', exact: true }).click()
  await declining.waitFor({ state: 'detached' })
  await approving.locator('[data-decline-reason]').getByText(reason).waitFor()
  check(true, 'a decline with a reason shows it in the publication history')
  await drainQueue()
  await again.goto(`${app}/notifications`)
  check(
    await shown(again.getByText(`Reason: ${reason}`)),
    'and the person who asked reads it in their inbox'
  )
  await again.close()
  await client.close()

  // German, and a phone.
  const german = await signedIn(browser, 'owner', 'light', 1280, 'de-DE')
  const deutsch = await german.newPage()
  await deutsch.goto(shop)
  await deutsch.getByText('Was sich für Besucher ändert').waitFor()
  check(
    (await deutsch.getByText('Auf der Website einbauen').count()) === 1 &&
      (await deutsch.getByText('Hotjar kommt in Statistik dazu').count()) === 1,
    'the workspace reads in German'
  )
  await german.close()

  // The script clicks faster than a person: start the phone with a fresh request limit.
  await run(['php', 'artisan', 'cache:clear'])
  const phone = await signedIn(browser, 'owner', 'light', 360)
  const small = await phone.newPage()
  const overflow: string[] = []
  for (const section of SECTIONS) {
    await small.goto(section === 'overview' ? shop : `${shop}/${section}`)
    await settled(small)
    // The page, and anything of the section that reaches past the canvas's right edge,
    // which the canvas would clip rather than scroll.
    const extra = await small.evaluate(() => {
      const main = document.querySelector('main')
      const edge = main?.getBoundingClientRect().right ?? 0
      // Visually hidden text is a 1 px clip; inside a scroller or a clipping box, that box decides.
      const hidden = (element: Element) => {
        const style = getComputedStyle(element)
        return style.clipPath !== 'none' || style.clip !== 'auto'
      }
      const contains = (element: Element) =>
        hidden(element) || getComputedStyle(element).overflowX !== 'visible'
      let past = 0
      for (const element of main?.querySelectorAll('*') ?? []) {
        const box = element.getBoundingClientRect()
        if (box.width === 0 || box.height === 0 || hidden(element)) continue
        let parent = element.parentElement
        let inside = false
        while (parent && parent !== main) {
          if (contains(parent)) inside = true
          parent = parent.parentElement
        }
        if (!inside) past = Math.max(past, Math.round(box.right - edge))
      }
      return Math.max(
        document.documentElement.scrollWidth - document.documentElement.clientWidth,
        past
      )
    })
    if (extra > 0) overflow.push(`${section} +${extra}px`)
  }
  check(
    overflow.length === 0,
    `no section scrolls sideways at 360 px (${overflow.join(', ') || 'none'})`
  )
  // While editing the look on a phone the preview is one tap away in the save bar.
  await small.goto(`${shop}/theme`)
  await small.locator('[data-layout="modal"]').click()
  await small.locator('[data-dirty="true"] [data-preview-open]').click()
  const sheet = small.locator('[data-preview-sheet]')
  await sheet.locator('[data-preview][data-drawn="true"]').waitFor()
  check(
    (await sheet.locator('iframe:not(.invisible)').count()) === 1,
    'on a phone the save bar opens the banner preview while editing'
  )
  await small.keyboard.press('Escape')
  await sheet.waitFor({ state: 'detached' })
  await phone.close()
  await owner.close()

  if (shots)
    await screenshots(browser, {
      shop,
      draft: `${app}/projects/${projects['Praxis Sommer']}`,
      magazine,
    })
} finally {
  await browser?.close()
  if (server.pid) process.kill(-server.pid)
  await rm(work, { recursive: true, force: true })
}

console.log(
  problems.length ? `\n✗ ${problems.length} problem(s)` : '\n✓ the project workspace works'
)
process.exit(problems.length ? 1 : 0)

/** The demo projects by name, as the signed-in person may list them. */
async function projectIds(page: Page): Promise<Record<string, string>> {
  await page.goto(`${app}/projects`)
  return page.evaluate(async () => {
    const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '')
    const response = await fetch('/rq/subscribe', {
      method: 'POST',
      headers: {
        'content-type': 'application/json',
        accept: 'application/json',
        'x-xsrf-token': token,
      },
      body: JSON.stringify({ query: 'projects.list', args: { clientId: null } }),
    })
    const { result } = (await response.json()) as { result: { id: string; name: string }[] }
    return Object.fromEntries(result.map((project) => [project.name, project.id]))
  })
}

/** Whether something becomes true within a few seconds: for what a refetch brings. */
async function eventually(read: () => Promise<boolean>, ms = 8000): Promise<boolean> {
  const end = Date.now() + ms
  while (Date.now() < end) {
    if (await read()) return true
    await Bun.sleep(100)
  }
  return false
}

/** Every panel has its data: no skeleton is left. */
async function settled(page: Page): Promise<void> {
  await page.locator('main').waitFor()
  await page.waitForLoadState('networkidle')
  await page.waitForFunction(() => document.querySelector('main [data-slot="skeleton"]') === null)
  await page.waitForTimeout(350)
}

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
    timezoneId: 'UTC',
  })
  const page = await context.newPage()
  await page.goto(`${app}/dev/login/${role}`)
  await page.waitForURL(`${app}/`)
  await page.close()
  return context
}

async function screenshots(
  browser: Browser,
  urls: { shop: string; draft: string; magazine: string }
): Promise<void> {
  const out = join(root, 'evidence/ux/project')
  await rm(out, { recursive: true, force: true })
  await mkdir(out, { recursive: true })

  // Something for the client's person to approve.
  const agency = await signedIn(browser, 'owner')
  const asking = await agency.newPage()
  await asking.goto(`${urls.magazine}/theme`)
  await asking.locator('[data-preset="accent"]').click()
  await asking.getByRole('button', { name: 'Save theme' }).click()
  await asking.getByText('Theme saved').waitFor()
  await asking.locator('[data-publish]').click()
  await asking
    .getByRole('dialog')
    .getByRole('button', { name: 'Ask the client to approve' })
    .click()
  await asking.locator('[data-publish-result]').waitFor()
  await agency.close()

  // From lg up the canvas scrolls inside itself: grow the window to what it holds.
  const capture = async (
    page: Page,
    name: string,
    width: number,
    height: number,
    whole = true
  ): Promise<void> => {
    if (whole) {
      const needed = await page.evaluate(() => {
        let tallest = document.documentElement.scrollHeight
        for (const element of document.querySelectorAll('*')) {
          if (
            element.scrollHeight > element.clientHeight + 4 &&
            getComputedStyle(element).overflowY !== 'visible' &&
            element.closest('[role="dialog"], [role="listbox"], ul, ol') === null
          )
            tallest = Math.max(tallest, element.scrollHeight + 140)
        }
        return tallest
      })
      await page.setViewportSize({ width, height: Math.min(Math.max(needed, height), 6000) })
      await page.waitForTimeout(200)
    }
    await page.screenshot({
      path: join(out, `${name}.png`),
      fullPage: whole,
    })
    await page.setViewportSize({ width, height })
  }

  for (const scheme of ['light', 'dark'] as const) {
    for (const width of [360, 768, 1280]) {
      const height = width < 500 ? 780 : 900
      const context = await signedIn(browser, 'owner', scheme, width)
      const page = await context.newPage()

      const shot = (name: string, whole = true) =>
        capture(page, `${name}-${width}-${scheme}`, width, height, whole)

      for (const section of SECTIONS) {
        await page.goto(section === 'overview' ? urls.shop : `${urls.shop}/${section}`)
        await settled(page)
        // The banner preview draws in a frame of its own.
        if (section === 'theme') await page.waitForTimeout(1500)
        await shot(section)
      }

      await page.goto(urls.draft)
      await settled(page)
      await shot('overview-new')

      // TCF off: the status and what turning it on needs.
      await page.goto(`${urls.draft}/tcf`)
      await page.locator('[data-tcf-off]').waitFor()
      await settled(page)
      await shot('tcf-off')

      // A translation that ships AI drafts nobody checked.
      await page.goto(`${urls.shop}/texts`)
      await page.getByRole('tab', { name: /Danish/ }).click()
      await page.locator('[data-locale-review]').waitFor()
      await settled(page)
      await shot('texts-drafts', false)

      await page.goto(`${urls.shop}/services`)
      await settled(page)
      await page.locator('[data-add-service]').click()
      const dialog = page.getByRole('dialog')
      await dialog.getByRole('option', { name: /^Google Tag Manager/ }).waitFor()
      await page.waitForTimeout(300)
      await shot('add-service', false)
      await dialog.getByRole('combobox', { name: /Search by name/ }).fill('tag manager')
      await page.keyboard.press('Enter')
      await page.locator('[data-service-configure]').waitFor()
      await page.keyboard.type('GTM-AB')
      await page.keyboard.press('Tab')
      await page.waitForTimeout(300)
      await shot('add-service-configure', false)
      await page.keyboard.press('Escape')
      await page.keyboard.press('Escape')
      await dialog.waitFor({ state: 'detached' })

      await page.locator('[data-publish]').click()
      await dialog.getByText('What changes for visitors').waitFor()
      await bannersDrawn(page)
      await shot('publish-review', false)
      await page.keyboard.press('Escape')
      await dialog.waitFor({ state: 'detached' })

      await page.goto(`${urls.shop}/texts`)
      await settled(page)
      await page.getByRole('combobox', { name: 'Compare with' }).click()
      await page.getByRole('option', { name: 'English' }).click()
      await page.waitForTimeout(300)
      await shot('texts-compare')
      await context.close()

      const client = await signedIn(browser, 'client', scheme, width)
      const approving = await client.newPage()
      await approving.goto(urls.magazine)
      await settled(approving)
      await bannersDrawn(approving)
      await capture(approving, `overview-client-${width}-${scheme}`, width, height)
      await approving.getByRole('button', { name: 'Decline', exact: true }).click()
      const decline = approving.getByRole('dialog')
      await decline.getByLabel('Reason (optional)').fill('The new colours do not match our brand.')
      await approving.waitForTimeout(300)
      await capture(approving, `decline-client-${width}-${scheme}`, width, height, false)
      await approving.keyboard.press('Escape')
      await decline.waitFor({ state: 'detached' })
      await client.close()
    }
  }
  console.log(`✓ screenshots in ${out}`)
}

/** Whether a locator shows up within a few seconds, for checks on a page still loading. */
async function shown(locator: ReturnType<Page['locator']>): Promise<boolean> {
  return locator
    .waitFor({ timeout: 10_000 })
    .then(() => true)
    .catch(() => false)
}

/** What `schedule:run` does every minute on a shared host: deliver what is queued. */
async function drainQueue(): Promise<void> {
  await run(['php', 'artisan', 'queue:work', '--queue=reactive,default', '--stop-when-empty'])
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

/** The live and the proposed banner side by side have both drawn. */
async function bannersDrawn(page: Page): Promise<void> {
  await page.waitForFunction(() => {
    const previews = [...document.querySelectorAll('[data-before-after] [data-preview]')]
    return (
      previews.length > 0 &&
      previews.every((preview) => preview.getAttribute('data-drawn') === 'true')
    )
  })
  await page.waitForTimeout(300)
}
