<script setup lang="ts">
import type { DistributionItem } from '~/components/stats/DistributionList.vue'
import DistributionList from '~/components/stats/DistributionList.vue'
import StatPanel from '~/components/stats/StatPanel.vue'
import { Skeleton } from '~/components/ui/skeleton'
import { Tabs, TabsList, TabsTrigger } from '~/components/ui/tabs'
import { useStatsFormat } from '~/composables/useConsentStats'
import { optInRate, totalsOf } from '~/lib/consent-stats'
import { useI18n } from '~/plugins/i18n'

/**
 * The period's choices by region, browser family or consent mode, largest
 * first, each with its share and its own opt-in rate, so it shows where
 * people answer differently and not only where they come from.
 */
const props = defineProps<{ stats: App.Data.ConsentStatsData | undefined }>()

const { t, locale } = useI18n()
const format = useStatsFormat()

const DIMENSIONS = ['regions', 'browsers', 'modes'] as const
type Dimension = (typeof DIMENSIONS)[number]
const dimension = ref<Dimension>('regions')

const SINGULAR = { regions: 'region', browsers: 'browser', modes: 'mode' } as const

const regionNames = computed(() => new Intl.DisplayNames([locale.value], { type: 'region' }))

/** `DE` as "Germany", `US-CA` as "United States, CA"; the EEA and a missing region in words. */
function regionName(segment: string) {
  if (segment === '') return t('stats.breakdown.unknownRegion')
  if (segment === 'EEA') return t('stats.breakdown.eea')
  const [country = segment, part] = segment.split('-')
  const name = regionNames.value.of(country) ?? country
  return part ? `${name}, ${part}` : name
}

const name = (segment: string) => {
  if (dimension.value === 'regions') return regionName(segment)
  if (dimension.value === 'modes') return t(`stats.breakdown.${segment}`)
  return segment
}

const rate = (segment: Pick<App.Data.ConsentSegmentData, 'records' | 'rejected'>) => {
  const share = optInRate(segment)
  return share === null ? undefined : format.wholePercent(share)
}

const total = computed(() => (props.stats ? totalsOf(props.stats.current) : null))

const items = computed<DistributionItem[]>(() =>
  (props.stats?.[dimension.value] ?? []).map((segment) => ({
    key: segment.segment,
    name: name(segment.segment),
    value: segment.records,
    detail: rate(segment),
  }))
)

/** The opt-in rate of everything past the listed rows: the period's totals less the rows shown. */
function restRate(rest: DistributionItem[]) {
  const stats = props.stats
  if (!stats || !total.value) return undefined
  const folded = new Set(rest.map((item) => item.key))
  const shown = stats[dimension.value].filter((segment) => !folded.has(segment.segment))
  return rate({
    records: total.value.records - shown.reduce((sum, segment) => sum + segment.records, 0),
    rejected: total.value.rejected - shown.reduce((sum, segment) => sum + segment.rejected, 0),
  })
}
</script>

<template>
  <StatPanel :title="t('stats.breakdown.title')">
    <div class="grid gap-3">
      <Tabs
        v-model="dimension"
        class="scroll-fade-x overflow-x-auto"
      >
        <TabsList :aria-label="t('stats.breakdown.show')">
          <TabsTrigger
            v-for="option in DIMENSIONS"
            :key="option"
            :value="option"
          >
            {{ t(`stats.breakdown.${option}`) }}
          </TabsTrigger>
        </TabsList>
      </Tabs>
      <Skeleton
        v-if="!stats"
        class="h-64 w-full"
      />
      <p
        v-else-if="items.length === 0"
        class="flex h-64 items-center justify-center text-sm text-muted"
      >
        {{ t('stats.breakdown.none') }}
      </p>
      <DistributionList
        v-else
        class="min-h-64"
        :items="items"
        :total="total?.records"
        :limit="6"
        :name-label="t(`stats.breakdown.${SINGULAR[dimension]}`)"
        :value-label="t('stats.breakdown.choices')"
        :detail-label="t('stats.breakdown.optIn')"
        :other-detail="restRate"
      />
    </div>
  </StatPanel>
</template>
