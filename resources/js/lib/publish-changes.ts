import type { ProjectSection } from '~/lib/project-routes'

type Change = App.Data.PublishChangeData
type Translate = (key: string, values?: Record<string, unknown>) => string

/** Where a kind of change is edited, and the icon its line carries. */
const PLACES = {
  'service-added': ['services', 'lucide:plus'],
  'service-removed': ['services', 'lucide:minus'],
  'service-moved': ['services', 'lucide:arrow-right-left'],
  'service-changed': ['services', 'lucide:pencil'],
  'service-updated': ['services', 'lucide:circle-arrow-up'],
  'category-added': ['services', 'lucide:folder-plus'],
  'category-removed': ['services', 'lucide:folder-minus'],
  'category-preselected': ['services', 'lucide:toggle-right'],
  'script-added': ['scripts', 'lucide:file-code-2'],
  'script-removed': ['scripts', 'lucide:file-x-2'],
  'script-changed': ['scripts', 'lucide:file-cog'],
  texts: ['texts', 'lucide:type'],
  'locale-added': ['settings', 'lucide:languages'],
  'locale-removed': ['settings', 'lucide:languages'],
  'default-locale': ['settings', 'lucide:languages'],
  links: ['settings', 'lucide:link'],
  layout: ['theme', 'lucide:panel-bottom'],
  position: ['theme', 'lucide:move'],
  look: ['theme', 'lucide:palette'],
  'settings-button': ['theme', 'lucide:cookie'],
  'settings-button-margin': ['theme', 'lucide:cookie'],
  'settings-button-icon': ['theme', 'lucide:cookie'],
  'language-switcher': ['theme', 'lucide:languages'],
  'service-switches': ['theme', 'lucide:toggle-right'],
  'shared-consent': ['settings', 'lucide:link-2'],
  'policy-default': ['policy', 'lucide:scale'],
  'policy-regions': ['policy', 'lucide:globe'],
  'policy-reask': ['policy', 'lucide:timer-reset'],
  'policy-reask-accept': ['policy', 'lucide:timer-reset'],
  'consent-mode': ['policy', 'lucide:scale'],
  'tcf-on': ['tcf', 'lucide:megaphone'],
  'tcf-off': ['tcf', 'lucide:megaphone-off'],
  'tcf-vendors': ['tcf', 'lucide:megaphone'],
  'tcf-atps': ['tcf', 'lucide:megaphone'],
  'tcf-restrictions': ['tcf', 'lucide:megaphone'],
  'experiment-started': ['experiment', 'lucide:split'],
  'experiment-stopped': ['experiment', 'lucide:split'],
} as const satisfies Record<App.Enums.PublishChangeType, readonly [ProjectSection, string]>

const FIXED_CATEGORIES = new Set(['necessary', 'functional', 'analytics', 'marketing'])

/** A category as the admin names it: the fixed four translated, a custom one by its key. */
const category = (t: Translate, key: string | null): string =>
  key !== null && FIXED_CATEGORIES.has(key) ? t(`projects.categories.${key}`) : (key ?? '')

/**
 * One change of a publish as a line a person reads: the sentence, the icon,
 * and the project section where it was made.
 */
export function describeChange(change: Change, t: Translate) {
  const [section, icon] = PLACES[change.type]
  const named = FIXED_CATEGORIES.has(change.key ?? '')
    ? category(t, change.key)
    : (change.name ?? change.key ?? '')

  // The settings button's margins come as "side,bottom".
  const margin = change.type === 'settings-button-margin' ? (change.to ?? '').split(',') : []

  const values: Record<App.Enums.PublishChangeType, Record<string, unknown>> = {
    'service-added': { name: change.name, to: category(t, change.to) },
    'service-removed': { name: change.name },
    'service-moved': {
      name: change.name,
      from: category(t, change.from),
      to: category(t, change.to),
    },
    'service-changed': { name: change.name },
    'service-updated': { name: change.name, version: change.to },
    'category-added': { name: named },
    'category-removed': { name: named },
    'category-preselected': { name: named },
    'script-added': { name: change.name },
    'script-removed': { name: change.name },
    'script-changed': { name: change.name },
    texts: { language: t(`projects.locales.${change.key}`), count: change.count },
    'locale-added': { language: t(`projects.locales.${change.key}`) },
    'locale-removed': { language: t(`projects.locales.${change.key}`) },
    'default-locale': {
      from: t(`projects.locales.${change.from}`),
      to: t(`projects.locales.${change.to}`),
    },
    links: {},
    layout: {
      from: t(`projects.theme.layouts.${change.from}`),
      to: t(`projects.theme.layouts.${change.to}`),
    },
    position: {
      from: t(`projects.theme.positions.${change.from}`),
      to: t(`projects.theme.positions.${change.to}`),
    },
    look: {},
    'settings-button': { to: change.to && t(`projects.theme.trigger.places.${change.to}`) },
    'settings-button-margin': { side: margin[0], bottom: margin[1] },
    'settings-button-icon': { to: t(`projects.theme.trigger.icons.${change.to}`) },
    'language-switcher': {},
    'service-switches': {},
    'shared-consent': { to: change.to },
    'policy-default': {
      from: t(`projects.policy.modes.${change.from}`),
      to: t(`projects.policy.modes.${change.to}`),
    },
    'policy-regions': { count: change.count },
    'policy-reask': { from: change.from, to: change.to },
    'policy-reask-accept': { from: change.from, to: change.to },
    'consent-mode': { from: change.from, to: change.to },
    'tcf-on': {},
    'tcf-off': {},
    'tcf-vendors': { count: change.count },
    'tcf-atps': { count: change.count },
    'tcf-restrictions': { from: change.from || '–', to: change.to || '–' },
    'experiment-started': { split: change.count },
    'experiment-stopped': {},
  }

  // The preselected switch reads differently on and off, and so do the
  // settings button, its margins, the language switcher, the service switches and
  // shared consent when they are removed. An edge button has no margin from the side.
  const key =
    change.type === 'category-preselected'
      ? `projects.changes.category-preselected-${change.to}`
      : (change.type === 'settings-button' ||
            change.type === 'settings-button-margin' ||
            change.type === 'language-switcher' ||
            change.type === 'service-switches' ||
            change.type === 'shared-consent') &&
          change.to === null
        ? `projects.changes.${change.type}-off`
        : change.type === 'settings-button-margin' && change.key?.startsWith('edge')
          ? 'projects.changes.settings-button-margin-edge'
          : `projects.changes.${change.type}`

  return { text: t(key, values[change.type]), icon, section }
}

/**
 * What a before-and-after pair is about: a link by its name, a banner text
 * by its field, a category's or service's text by whose it is.
 */
export function describeDiff(diff: App.Data.PublishDiffData, t: Translate): string {
  if (diff.key === 'privacyPolicy' || diff.key === 'imprint')
    return t(`projects.changes.linkNames.${diff.key}`)

  const [group, , field] = diff.key.split('.')
  if (group === 'banner') return t(`projects.texts.keys.${diff.key.slice('banner.'.length)}`)

  return t(field === 'name' ? 'projects.texts.name' : 'projects.texts.description', {
    of: diff.name ?? '',
  })
}
