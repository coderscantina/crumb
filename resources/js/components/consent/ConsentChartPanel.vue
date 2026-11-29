<script setup lang="ts">
import StackedBarChart from '~/components/stats/StackedBarChart.vue'
import StatPanel from '~/components/stats/StatPanel.vue'
import TrendChart from '~/components/stats/TrendChart.vue'
import { Skeleton } from '~/components/ui/skeleton'
import { Tabs, TabsList, TabsTrigger } from '~/components/ui/tabs'
import { useStatsFormat } from '~/composables/useConsentStats'
import { customChoices, optInRate, stepsOf, totalsOf } from '~/lib/consent-stats'
import { useI18n } from '~/plugins/i18n'

/**
 * The period over time, two ways. Choices: one bar per day (per week for a
 * longer period) split into accepted everything, chose per category and
 * rejected everything, so volume and mix are read together. Opt-in rate:
 * the share that accepted at least one thing, as a line against the same
 * line of the period before.
 */
const props = defineProps<{ stats: App.Data.ConsentStatsData | undefined }>()

const { t } = useI18n()
const format = useStatsFormat()

const view = ref<'volume' | 'optIn'>('volume')

const steps = computed(() => (props.stats ? stepsOf(props.stats) : []))
const names = computed(() => steps.value.map((step) => format.day(step.from)))
const titles = computed(() => steps.value.map((step) => format.range(step.from, step.to)))

const outcomes = computed(() => {
  const now = props.stats ? totalsOf(props.stats.current) : null
  return [
    {
      key: 'accepted',
      label: t('stats.choices.accepted'),
      color: 'var(--series-1)',
      values: steps.value.map((step) => step.current.accepted),
      summary: now ? format.count(now.accepted) : undefined,
    },
    {
      key: 'custom',
      label: t('stats.choices.custom'),
      color: 'var(--series-3)',
      values: steps.value.map((step) => customChoices(step.current)),
      summary: now ? format.count(customChoices(now)) : undefined,
    },
    {
      key: 'rejected',
      label: t('stats.choices.rejected'),
      color: 'var(--series-2)',
      values: steps.value.map((step) => step.current.rejected),
      summary: now ? format.count(now.rejected) : undefined,
    },
  ]
})

const rates = computed(() => {
  const share = (rate: number | null) => (rate === null ? undefined : format.percent(rate))
  return [
    {
      key: 'current',
      label: t('stats.choices.current'),
      color: 'var(--series-1)',
      values: steps.value.map((step) => optInRate(step.current)),
      summary: props.stats ? share(optInRate(totalsOf(props.stats.current))) : undefined,
    },
    {
      key: 'previous',
      label: t('stats.choices.previous'),
      color: 'var(--series-other)',
      values: steps.value.map((step) => optInRate(step.previous)),
      summary: props.stats ? share(optInRate(totalsOf(props.stats.previous))) : undefined,
      dashed: true,
    },
  ]
})
</script>

<template>
  <StatPanel :title="t('stats.choices.title')">
    <template #actions>
      <Tabs v-model="view">
        <TabsList :aria-label="t('stats.choices.show')">
          <TabsTrigger value="volume">{{ t('stats.choices.volume') }}</TabsTrigger>
          <TabsTrigger value="optIn">{{ t('stats.choices.optIn') }}</TabsTrigger>
        </TabsList>
      </Tabs>
    </template>
    <Skeleton
      v-if="!stats"
      class="h-[273px] w-full"
    />
    <StackedBarChart
      v-else-if="view === 'volume'"
      :label="t('stats.choices.volumeLabel')"
      :steps="names"
      :titles="titles"
      :series="outcomes"
      :format="format.count"
      :tick-format="format.compact"
    />
    <TrendChart
      v-else
      :label="t('stats.choices.optInLabel')"
      :steps="names"
      :titles="titles"
      :series="rates"
      :format="format.percent"
      :bounds="[0, 1]"
      fitted
    />
  </StatPanel>
</template>
