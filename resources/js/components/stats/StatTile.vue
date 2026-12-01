<script setup lang="ts">
import type { RouteLocationRaw } from 'vue-router'

import ChangeIndicator from '~/components/stats/ChangeIndicator.vue'
import Sparkline from '~/components/stats/Sparkline.vue'
import { Skeleton } from '~/components/ui/skeleton'

/**
 * One figure of the strip of four: a quiet label, the value as the loudest
 * thing in it with its change against the period before, one line of detail
 * that can link to where the number is acted on, and a sparkline over the
 * period. Pointing at the sparkline puts that step's date in the label row
 * and its value in place of the figure. Every row has a fixed height, so the
 * figure is the same size loading, loaded and pointed at.
 *
 * The figures sit on the paper as one strip, divided by hairlines: four
 * columns from `lg`, two from `sm`, and on a phone one short row each with
 * the sparkline beside the text. The strip's own edges come from its `dl`.
 */
const props = defineProps<{
  label: string
  /** `null` while loading. */
  value: string | null
  detail?: string
  /** Makes the detail a link to the place the number is acted on. */
  detailTo?: RouteLocationRaw
  change?: InstanceType<typeof ChangeIndicator>['$props']
  /** One value per step of the period; `null` where a step has none. */
  series?: Array<number | null>
  /** The name of each step, shown while it is pointed at. */
  steps?: string[]
  format?: (value: number) => string
  /** Whether the sparkline starts at zero (counts) or spans its own range (rates). */
  fromZero?: boolean
}>()

const hovered = ref<number | null>(null)

const readout = computed(() => {
  if (hovered.value === null || !props.series) return null
  const value = props.series[hovered.value] ?? null
  return {
    step: props.steps?.[hovered.value] ?? '',
    value: value === null ? '–' : (props.format?.(value) ?? String(value)),
  }
})
</script>

<template>
  <div
    class="flex min-w-0 flex-col gap-1 border-border pt-3.5 pb-3 max-sm:flex-row max-sm:items-center max-sm:gap-4 max-sm:py-3 max-sm:not-first:border-t sm:px-6 sm:max-lg:odd:pl-0 sm:max-lg:even:border-l sm:max-lg:nth-[n+3]:border-t lg:first:pl-0 lg:not-first:border-l"
  >
    <div class="flex min-w-0 flex-col gap-1 max-sm:flex-1">
      <dt class="flex h-5 items-baseline justify-between gap-2 text-sm text-muted select-none">
        <span class="truncate">{{ label }}</span>
        <span
          v-if="readout"
          class="shrink-0 tabular-nums"
          aria-hidden="true"
          >{{ readout.step }}</span
        >
      </dt>
      <dd class="flex h-8 min-w-0 items-baseline gap-2">
        <Skeleton
          v-if="value === null"
          class="my-1 h-6 w-20"
        />
        <template v-else>
          <span class="truncate text-2xl font-semibold tracking-tight text-primary tabular-nums">
            {{ readout?.value ?? value }}
          </span>
          <ChangeIndicator
            v-if="change && !readout"
            v-bind="change"
          />
        </template>
      </dd>
      <dd class="h-5 truncate text-sm text-muted tabular-nums">
        <RouterLink
          v-if="value !== null && detail && detailTo"
          :to="detailTo"
          class="rounded-sm underline decoration-border-strong underline-offset-2 hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
        >
          {{ detail }}
        </RouterLink>
        <template v-else>{{ value === null ? '' : detail }}</template>
      </dd>
    </div>
    <dd
      v-if="series"
      class="mt-auto pt-1 max-sm:mt-0 max-sm:w-24 max-sm:shrink-0 max-sm:pt-0"
    >
      <Sparkline
        :values="series"
        :from-zero="fromZero"
        @hover="hovered = $event"
      />
    </dd>
  </div>
</template>
