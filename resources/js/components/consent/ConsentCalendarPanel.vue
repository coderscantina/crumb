<script setup lang="ts">
import CalendarHeatmap from '~/components/stats/CalendarHeatmap.vue'
import StatPanel from '~/components/stats/StatPanel.vue'
import { Skeleton } from '~/components/ui/skeleton'
import { useStatsFormat } from '~/composables/useConsentStats'
import type { StatsScope } from '~/lib/consent-stats'
import { dayAt } from '~/lib/consent-stats'
import { useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * A year of choices, day by day. Always the last twelve months, whatever
 * period the page shows: the calendar is for the pattern (weekdays, seasons,
 * the week a banner changed), which a short period does not have.
 */
const props = defineProps<{ scope: StatsScope }>()

const { t } = useI18n()
const format = useStatsFormat()

const year = useReactiveQuery('consentRecords.stats', () => ({ ...props.scope, days: 365 }), {
  list: true,
})

const value = (count: number) => t('stats.calendar.value', { count, amount: format.count(count) })

/** The year in one line: how many choices, and the day with the most. */
const summary = computed(() => {
  const data = year.data.value
  if (!data) return undefined
  const records = data.current.records
  const total = records.reduce((sum, day) => sum + day, 0)
  if (total === 0) return undefined
  const busiest = records.indexOf(Math.max(...records))
  return t('stats.calendar.summary', {
    amount: value(total),
    day: format.fullDay(dayAt(data.from, busiest)),
  })
})
</script>

<template>
  <StatPanel
    :title="t('stats.calendar.title')"
    :meta="t('stats.calendar.meta')"
  >
    <Skeleton
      v-if="!year.data.value"
      class="h-[212px] w-full"
    />
    <CalendarHeatmap
      v-else
      :label="t('stats.calendar.label')"
      :from="year.data.value.from"
      :values="year.data.value.current.records"
      :format="value"
      :summary="summary"
      :format-day="format.fullDay"
      :format-month="format.month"
      :format-weekday="format.weekday"
    />
  </StatPanel>
</template>
