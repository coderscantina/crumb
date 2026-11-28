<script setup lang="ts">
import type { RouteLocationRaw } from 'vue-router'

import type { MeterItem } from '~/components/stats/MeterList.vue'
import MeterList from '~/components/stats/MeterList.vue'
import StatPanel from '~/components/stats/StatPanel.vue'
import { Skeleton } from '~/components/ui/skeleton'
import { useStatsFormat } from '~/composables/useConsentStats'
import { useI18n } from '~/plugins/i18n'

/**
 * How often each category was accepted by the visitors who answered it, in
 * the banner's order, with the change against the period before. `to` makes
 * the names links to where categories are edited.
 */
const props = defineProps<{
  stats: App.Data.ConsentStatsData | undefined
  to?: RouteLocationRaw
}>()

const { t, te } = useI18n()
const format = useStatsFormat()

const name = (category: App.Data.ConsentSegmentData) =>
  te(`projects.categories.${category.segment}`)
    ? t(`projects.categories.${category.segment}`)
    : (category.name ?? category.segment)

const items = computed<MeterItem[]>(() =>
  (props.stats?.categories ?? []).map((category) => {
    const share = category.records === 0 ? null : category.accepted / category.records
    const before =
      category.previousRecords === 0 ? null : category.previousAccepted / category.previousRecords
    return {
      key: category.segment,
      label: name(category),
      share,
      value: share === null ? '' : format.percent(share),
      detail:
        share === null
          ? t('stats.categories.none')
          : t('stats.categories.counts', {
              accepted: format.count(category.accepted),
              rejected: format.count(category.rejected),
            }),
      change:
        share === null || before === null || props.stats === undefined
          ? undefined
          : {
              value: Math.round((share - before) * 1000),
              label: format.points(share - before),
              good: 'up' as const,
              slight: Math.abs(share - before) <= before * 0.05,
              title: t(`stats.before.${props.stats.days}`),
            },
      to: props.to,
    }
  })
)
</script>

<template>
  <StatPanel :title="t('stats.categories.title')">
    <Skeleton
      v-if="!stats"
      class="h-48 w-full"
    />
    <MeterList
      v-else
      :items="items"
    />
  </StatPanel>
</template>
