/**
 * Checks template.tpl without a Tag Manager container:
 *
 *   bun run check
 *
 * Parses every section, checks the sandboxed code requires only APIs from
 * Google's API reference and that its permissions cover every global and
 * consent type it touches, then runs the scenarios of the ___TESTS___
 * section. The runner is a stand-in for Tag Manager's: plain JavaScript with
 * the test API (mock, runCode, assertApi, assertThat) and no sandbox rules,
 * so a pass here does not replace a run in the template editor.
 */
import { isDeepStrictEqual } from 'node:util'

const SECTIONS = [
  '___TERMS_OF_SERVICE___',
  '___INFO___',
  '___TEMPLATE_PARAMETERS___',
  '___SANDBOXED_JS_FOR_WEB_TEMPLATE___',
  '___WEB_PERMISSIONS___',
  '___TESTS___',
  '___NOTES___',
] as const
type Section = (typeof SECTIONS)[number]

/** Web template APIs, https://developers.google.com/tag-platform/tag-manager/templates/api */
const APIS = new Set([
  'addConsentListener',
  'addEventCallback',
  'aliasInWindow',
  'callInWindow',
  'callLater',
  'copyFromDataLayer',
  'copyFromWindow',
  'createArgumentsQueue',
  'createQueue',
  'decodeUri',
  'decodeUriComponent',
  'encodeUri',
  'encodeUriComponent',
  'fromBase64',
  'generateRandom',
  'getContainerVersion',
  'getCookieValues',
  'getQueryParameters',
  'getReferrerQueryParameters',
  'getReferrerUrl',
  'getTimestamp',
  'getTimestampMillis',
  'getType',
  'getUrl',
  'gtagSet',
  'injectHiddenIframe',
  'injectScript',
  'isConsentGranted',
  'JSON',
  'localStorage',
  'logToConsole',
  'makeInteger',
  'makeNumber',
  'makeString',
  'makeTableMap',
  'Math',
  'Object',
  'parseUrl',
  'queryPermission',
  'readCharacterSet',
  'readTitle',
  'sendPixel',
  'setCookie',
  'setDefaultConsentState',
  'setInWindow',
  'sha256',
  'templateStorage',
  'toBase64',
  'updateConsentState',
])

/** https://developers.google.com/tag-platform/tag-manager/templates/gallery */
const CATEGORIES = new Set([
  'ADVERTISING',
  'AFFILIATE_MARKETING',
  'ANALYTICS',
  'ATTRIBUTION',
  'CHAT',
  'CONVERSIONS',
  'DATA_WAREHOUSING',
  'EMAIL_MARKETING',
  'EXPERIMENTATION',
  'HEAT_MAP',
  'LEAD_GENERATION',
  'MARKETING',
  'PERSONALIZATION',
  'REMARKETING',
  'SALES',
  'SESSION_RECORDING',
  'SOCIAL',
  'SURVEY',
  'TAG_MANAGEMENT',
  'UTILITY',
])

const SIGNALS = [
  'ad_storage',
  'ad_user_data',
  'ad_personalization',
  'analytics_storage',
  'functionality_storage',
  'personalization_storage',
  'security_storage',
]
const CRUMB_CATEGORIES = ['necessary', 'functional', 'analytics', 'marketing', 'none']

interface Param {
  type: string
  name: string
  defaultValue?: unknown
  selectItems?: { value: string }[]
  subParams?: Param[]
}
type Typed =
  | { type: 1; string: string }
  | { type: 8; boolean: boolean }
  | { type: 2; listItem: Typed[] }
  | Row
interface Row {
  type: 3
  mapKey: { type: 1; string: string }[]
  mapValue: Typed[]
}
interface Permission {
  instance: { key: { publicId: string }; param: { key: string; value: Typed }[] }
}
interface Scenario {
  name: string
  code: string
}

const problems: string[] = []
const check = (ok: boolean, problem: string): void => {
  if (!ok) problems.push(problem)
}

const source = await Bun.file(new URL('template.tpl', import.meta.url)).text()
const sections = parseSections(source)

const info = JSON.parse(sections.___INFO___) as Record<string, unknown>
check(info.type === 'TAG', 'INFO: type is not TAG')
check(isDeepStrictEqual(info.containerContexts, ['WEB']), 'INFO: containerContexts is not ["WEB"]')
const categories = info.categories as string[]
check(
  categories.length >= 1 && categories.length <= 3 && categories.every((c) => CATEGORIES.has(c)),
  'INFO: categories'
)

const params = (JSON.parse(sections.___TEMPLATE_PARAMETERS___) as Param[]).flatMap((p) => [
  p,
  ...(p.subParams ?? []),
])
for (const signal of SIGNALS) {
  const param = params.find((p) => p.name === signal)
  const values = param?.selectItems?.map((item) => item.value) ?? []
  check(
    param?.type === 'SELECT' && isDeepStrictEqual(values, CRUMB_CATEGORIES),
    `PARAMETERS: ${signal} is not a select of the crumb categories`
  )
  check(values.includes(String(param?.defaultValue)), `PARAMETERS: ${signal} has no valid default`)
}

const code = sections.___SANDBOXED_JS_FOR_WEB_TEMPLATE___
const required = [...code.matchAll(/require\('([^']+)'\)/g)].map((match) => match[1] ?? '')
for (const api of required)
  check(APIS.has(api), `CODE: require('${api}') is not a web template API`)

const permissions = JSON.parse(sections.___WEB_PERMISSIONS___) as Permission[]
const permission = (id: string): Permission | undefined =>
  permissions.find((p) => p.instance.key.publicId === id)
const rows = (id: string, key: string): Record<string, string | boolean>[] => {
  const list = permission(id)?.instance.param.find((p) => p.key === key)?.value
  return list?.type === 2
    ? list.listItem
        .filter((item): item is Row => item.type === 3)
        .map((row) =>
          Object.fromEntries(
            row.mapKey.map((k, i) => {
              const value = row.mapValue[i]
              return [
                k.string,
                value?.type === 1 ? value.string : value?.type === 8 ? value.boolean : '',
              ]
            })
          )
        )
    : []
}
const globals = rows('access_globals', 'keys')
const allowed = (key: string, access: 'read' | 'execute'): boolean =>
  globals.some((g) => g.key === key && g[access] === true)
for (const [, key] of code.matchAll(/callInWindow\('([^']+)'/g))
  check(allowed(key ?? '', 'execute'), `PERMISSIONS: no execute on ${key}`)
for (const [, key] of code.matchAll(/copyFromWindow\('([^']+)'/g))
  check(allowed(key ?? '', 'read'), `PERMISSIONS: no read on ${key}`)
const writable = rows('access_consent', 'consentTypes')
  .filter((row) => row.write === true)
  .map((row) => row.consentType)
for (const signal of SIGNALS)
  check(writable.includes(signal), `PERMISSIONS: no consent write on ${signal}`)
const dataLayerKeys = permission('write_data_layer')?.instance.param.find(
  (p) => p.key === 'keyPatterns'
)?.value
const writableKeys =
  dataLayerKeys?.type === 2
    ? dataLayerKeys.listItem.flatMap((item) => (item.type === 1 ? [item.string] : []))
    : []
for (const [, key] of code.matchAll(/gtagSet\('([^']+)'/g))
  check(writableKeys.includes(key ?? ''), `PERMISSIONS: no data layer write on ${key}`)
// 0023: advanced Consent Mode never passes ad click identifiers through URLs.
check(!writableKeys.includes('url_passthrough'), 'PERMISSIONS: url_passthrough is writable')
check(
  !required.includes('logToConsole') || permission('logging') !== undefined,
  'PERMISSIONS: logToConsole without logging'
)
for (const p of permissions) {
  const used: Record<string, string> = {
    logging: 'logToConsole',
    access_globals: 'callInWindow',
    access_consent: 'setDefaultConsentState',
    write_data_layer: 'gtagSet',
  }
  check(
    required.includes(used[p.instance.key.publicId] ?? ''),
    `PERMISSIONS: ${p.instance.key.publicId} is not used`
  )
}

const tests = Bun.YAML.parse(sections.___TESTS___) as { scenarios: Scenario[] }
let passed = 0
for (const scenario of tests.scenarios) {
  try {
    runScenario(code, scenario.code)
    passed++
  } catch (error) {
    problems.push(
      `TESTS: ${scenario.name}: ${error instanceof Error ? error.message : String(error)}`
    )
  }
}

if (problems.length > 0) {
  console.error(problems.map((p) => `✗ ${p}`).join('\n'))
  process.exit(1)
}
console.log(
  `✓ template.tpl: ${SECTIONS.length} sections, ${required.length} APIs, permissions cover the code, ${passed} test scenarios pass`
)

function parseSections(text: string): Record<Section, string> {
  const found = [...text.matchAll(/^(___[A-Z_]+___)$/gm)]
  const names = found.map((match) => match[1])
  if (!isDeepStrictEqual(names, [...SECTIONS])) throw new Error(`sections are ${names.join(', ')}`)
  return Object.fromEntries(
    found.map((match, i) => {
      const start = (match.index ?? 0) + (match[1]?.length ?? 0)
      return [match[1], text.slice(start, found[i + 1]?.index ?? text.length).trim()]
    })
  ) as Record<Section, string>
}

/** Runs one scenario: the template code behind recorded, mockable APIs. */
function runScenario(template: string, scenario: string): void {
  const calls = new Map<string, unknown[][]>()
  const mocks = new Map<string, (...args: unknown[]) => unknown>()
  const defaults: Record<string, (...args: unknown[]) => unknown> = {
    getType: (value) => (value === null ? 'null' : Array.isArray(value) ? 'array' : typeof value),
  }
  const api =
    (name: string) =>
    (...args: unknown[]): unknown => {
      calls.set(name, [...(calls.get(name) ?? []), args])
      return (mocks.get(name) ?? defaults[name])?.(...args)
    }
  const require = (name: string): unknown => {
    if (!APIS.has(name)) throw new Error(`require('${name}') is not an API`)
    return api(name)
  }
  const runCode = (data: Record<string, unknown>): void => {
    new Function('require', 'data', template)(require, {
      ...data,
      gtmOnSuccess: api('gtmOnSuccess'),
      gtmOnFailure: api('gtmOnFailure'),
    })
  }
  const assertApi = (name: string) => {
    const made = (): unknown[][] => calls.get(name) ?? []
    return {
      wasCalled: () => {
        if (made().length === 0) throw new Error(`${name} was not called`)
      },
      wasNotCalled: () => {
        if (made().length > 0) throw new Error(`${name} was called with ${JSON.stringify(made())}`)
      },
      wasCalledWith: (...args: unknown[]) => {
        if (!made().some((call) => isDeepStrictEqual(call, args))) {
          throw new Error(
            `${name} was not called with ${JSON.stringify(args)}, calls: ${JSON.stringify(made())}`
          )
        }
      },
    }
  }
  const assertThat = (actual: unknown) => ({
    isEqualTo: (expected: unknown) => {
      if (!isDeepStrictEqual(actual, expected))
        throw new Error(`${JSON.stringify(actual)} is not ${JSON.stringify(expected)}`)
    },
    isFunction: () => {
      if (typeof actual !== 'function') throw new Error(`${String(actual)} is not a function`)
    },
  })
  const mock = (name: string, implementation: (...args: unknown[]) => unknown): void => {
    mocks.set(name, implementation)
  }
  new Function('mock', 'runCode', 'assertApi', 'assertThat', 'require', scenario)(
    mock,
    runCode,
    assertApi,
    assertThat,
    require
  )
}
