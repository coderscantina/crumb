<script setup lang="ts">
import type { RouteLocationRaw } from 'vue-router'

import StatTile from '~/components/stats/StatTile.vue'
import { useStatsFormat } from '~/composables/useConsentStats'
import type { ConsentTotals } from '~/lib/consent-stats'
import { gpcShare, optInRate, rejectRate, stepsOf, totalsOf } from '~/lib/consent-stats'
import { useI18n } from '~/plugins/i18n'

/**
 * The four figures of a period, each with its change against the period
 * before and its course over the period: how many choices, the share that
 * opted in, the share that rejected everything, and the share that came
 * with a Global Privacy Control signal. The line under a figure says what
 * is behind it; `details` replaces it with something to act on.
 */
type Tile = 'choices' | 'optIn' | 'reject' | 'gpc'

const props = defineProps<{
  /** `undefined` while loading. */
  stats: App.Data.ConsentStatsData | undefined
  details?: Partial<Record<Tile, { text: string; to?: RouteLocationRaw }>>
}>()

const { t } = useI18n()
const format = useStatsFormat()

/** A change within a twentieth of the old value is not worth a colour. */
const slight = (now: number, before: number) => Math.abs(now - before) <= Math.abs(before) * 0.05

const tiles = computed(() => {
  const stats = props.stats
  const labels: Record<Tile, string> = {
    choices: t('stats.tiles.choices'),
    optIn: t('stats.tiles.optIn'),
    reject: t('stats.tiles.reject'),
    gpc: t('stats.tiles.gpc'),
  }
  if (!stats) {
    return (Object.keys(labels) as Tile[]).map((key) => ({ key, label: labels[key], value: null }))
  }

  const now = totalsOf(stats.current)
  const before = totalsOf(stats.previous)
  const steps = stepsOf(stats)
  const title = t(`stats.before.${stats.days}`)

  /** A share as a tile: the figure, its course, and its change in percentage points. */
  const share = (
    key: Tile,
    rate: (totals: ConsentTotals) => number | null,
    good: 'up' | 'down' | 'neither',
    color: string,
    detail: string
  ) => {
    const current = rate(now)
    const previous = rate(before)
    return {
      key,
      label: labels[key],
      value: current === null ? '–' : format.percent(current),
      detail,
      change:
        current === null || previous === null
          ? undefined
          : {
              // Rounded like the label, so a change that reads as zero shows nothing.
              value: Math.round((current - previous) * 1000),
              label: format.points(current - previous),
              good,
              slight: slight(current, previous),
              title,
            },
      series: steps.map((step) => rate(step.current)),
      format: format.percent,
      fromZero: false,
      color,
    }
  }

  return [
    {
      key: 'choices' as const,
      label: labels.choices,
      value: format.count(now.records),
      detail: t('stats.tiles.perDay', {
        count: format.count(Math.round(now.records / stats.days)),
      }),
      change:
        before.records === 0
          ? undefined
          : {
              value: Math.round(((now.records - before.records) / before.records) * 100),
              label: format.wholePercent(Math.abs(now.records - before.records) / before.records),
              title,
            },
      series: steps.map((step) => step.current.records),
      format: format.count,
      fromZero: true,
      color: 'var(--series-1)',
    },
    share(
      'optIn',
      optInRate,
      'up',
      'var(--series-1)',
      t('stats.tiles.acceptedAll', { count: format.count(now.accepted) })
    ),
    share(
      'reject',
      rejectRate,
      'down',
      'var(--series-2)',
      t('stats.tiles.rejectedAll', { count: format.count(now.rejected) })
    ),
    share(
      'gpc',
      gpcShare,
      'neither',
      'var(--series-3)',
      t('stats.tiles.gpcCount', { count: format.count(now.gpc) })
    ),
  ].map((tile) => ({
    ...tile,
    detail: props.details?.[tile.key]?.text ?? tile.detail,
    detailTo: props.details?.[tile.key]?.to,
    steps: steps.map((step) => format.range(step.from, step.to)),
  }))
})
</script>

<template>
  <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
    <StatTile
      v-for="tile in tiles"
      v-bind="tile"
      :key="tile.key"
    />
  </dl>
</template>
