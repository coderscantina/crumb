<script setup lang="ts">
import type { RouteLocationRaw } from 'vue-router'

import { useFormat } from '~/composables/useFormat'
import { useI18n } from '~/plugins/i18n'

/**
 * How a total splits over the members of one kind (regions, browsers,
 * projects): a ranked list, largest first, each row with its amount, its
 * share of the total and a bar as long as its amount against the largest.
 * One colour for every bar, because length already says how much and the
 * name says which. What does not fit in `limit` rows folds into one "Other"
 * row in a neutral tone. `detail` is a second figure per row, an opt-in rate
 * for example, named by `detailLabel`.
 */
export interface DistributionItem {
  key: string
  name: string
  value: number
  detail?: string
  /** Makes the name a link to that member's own page. */
  to?: RouteLocationRaw
}

const props = withDefaults(
  defineProps<{
    items: DistributionItem[]
    /** What the shares are of; the sum of the items when left out. */
    total?: number
    limit?: number
    nameLabel: string
    valueLabel: string
    detailLabel?: string
    /** The detail of everything folded into "Other", when it can be worked out. */
    otherDetail?: (rest: DistributionItem[]) => string | undefined
  }>(),
  { total: undefined, limit: 6, detailLabel: undefined, otherDetail: undefined }
)

const { t } = useI18n()
const { number } = useFormat()

const rows = computed(() => {
  const sorted = props.items.filter((item) => item.value > 0).toSorted((a, b) => b.value - a.value)
  const total = props.total ?? sorted.reduce((sum, item) => sum + item.value, 0)
  const shown = sorted.length > props.limit ? sorted.slice(0, props.limit - 1) : sorted
  const rest = total - shown.reduce((sum, item) => sum + item.value, 0)
  const list: Array<DistributionItem & { other?: true }> = [...shown]
  if (rest > 0) {
    list.push({
      key: '__other',
      name: t('stats.other'),
      value: rest,
      detail: props.otherDetail?.(sorted.slice(shown.length)),
      other: true,
    })
  }
  const largest = Math.max(1, ...list.map((row) => row.value))
  return list.map((row) => ({
    ...row,
    share: total > 0 ? row.value / total : 0,
    length: (row.value / largest) * 100,
  }))
})

const percent = (share: number) =>
  number(share, { style: 'percent', maximumFractionDigits: share < 0.1 ? 1 : 0 })
</script>

<template>
  <div class="text-base">
    <div
      class="flex items-baseline gap-3 pb-1 text-sm text-muted select-none"
      aria-hidden="true"
    >
      <span class="min-w-0 flex-1 truncate">{{ nameLabel }}</span>
      <span class="w-16 shrink-0 text-right">{{ valueLabel }}</span>
      <span class="w-12 shrink-0 text-right">{{ t('stats.share') }}</span>
      <span
        v-if="detailLabel"
        class="w-14 shrink-0 text-right"
      >
        {{ detailLabel }}
      </span>
    </div>
    <ul class="grid">
      <li
        v-for="row in rows"
        :key="row.key"
        class="grid h-10 content-center gap-1"
      >
        <div class="flex items-baseline gap-3">
          <span class="min-w-0 flex-1 truncate text-foreground">
            <RouterLink
              v-if="row.to"
              :to="row.to"
              class="rounded-sm text-primary underline decoration-border-strong underline-offset-2 hover:decoration-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
            >
              {{ row.name }}
            </RouterLink>
            <template v-else>{{ row.name }}</template>
          </span>
          <span class="w-16 shrink-0 text-right font-semibold text-primary tabular-nums">
            <span class="sr-only">{{ valueLabel }}</span>
            {{ number(row.value) }}
          </span>
          <span class="w-12 shrink-0 text-right text-sm text-muted tabular-nums">
            <span class="sr-only">{{ t('stats.share') }}</span>
            {{ percent(row.share) }}
          </span>
          <span
            v-if="detailLabel"
            class="w-14 shrink-0 text-right text-sm text-muted tabular-nums"
          >
            <span class="sr-only">{{ detailLabel }}</span>
            {{ row.detail ?? '–' }}
          </span>
        </div>
        <div
          class="h-1 rounded-full bg-fill"
          aria-hidden="true"
        >
          <div
            class="h-full min-w-1 rounded-full motion-safe:transition-[width] motion-safe:duration-300"
            :class="row.other ? 'bg-series-other' : 'bg-series-1'"
            :style="{ width: `${row.length}%` }"
          />
        </div>
      </li>
    </ul>
  </div>
</template>
