import { useLocalStorage } from '@vueuse/core'
import type { MaybeRefOrGetter } from 'vue'

import { useFormat } from '~/composables/useFormat'
import type { StatsPeriod, StatsScope } from '~/lib/consent-stats'
import { isStatsPeriod } from '~/lib/consent-stats'
import { useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

const stored = useLocalStorage<number>('crumb.stats.period', 30)

/**
 * The period every statistic is shown for. One choice for the whole app,
 * kept on this device, so the dashboard and a project's statistics agree
 * and a reload keeps it.
 */
export function useStatsPeriod() {
  return computed<StatsPeriod>({
    get: () => (isStatsPeriod(stored.value) ? stored.value : 30),
    set: (period) => {
      stored.value = period
    },
  })
}

/**
 * Consent statistics of a scope over the chosen period. The last result
 * stays on screen while another period loads, so nothing collapses.
 */
export function useConsentStats(scope: MaybeRefOrGetter<StatsScope>) {
  const days = useStatsPeriod()
  const query = useReactiveQuery(
    'consentRecords.stats',
    () => ({ ...toValue(scope), days: days.value }),
    { list: true }
  )

  return { days, stats: query.data }
}

/** How statistics write their numbers and days, in the viewer's locale. Days are UTC days. */
export function useStatsFormat() {
  const { t } = useI18n()
  const { number, date } = useFormat()

  const count = (value: number) => number(value)
  const compact = (value: number) =>
    value < 10_000
      ? number(value)
      : number(value, { notation: 'compact', maximumFractionDigits: 1 })
  const percent = (value: number) => number(value, { style: 'percent', maximumFractionDigits: 1 })
  const wholePercent = (value: number) =>
    number(value, { style: 'percent', maximumFractionDigits: 0 })
  /** A difference between two shares, in percentage points. */
  const points = (value: number) =>
    t('stats.points', { value: number(Math.abs(value) * 100, { maximumFractionDigits: 1 }) })

  const utc = (options: Intl.DateTimeFormatOptions) => (day: Date) =>
    date(day, { dateStyle: undefined, timeZone: 'UTC', ...options })
  const day = utc({ day: 'numeric', month: 'short' })
  const fullDay = utc({ weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' })
  const month = utc({ month: 'short' })
  const weekday = utc({ weekday: 'short' })
  const range = (from: Date, to: Date) =>
    from.getTime() === to.getTime() ? fullDay(from) : `${day(from)} – ${fullDay(to)}`

  return { count, compact, percent, wholePercent, points, day, fullDay, month, weekday, range }
}
