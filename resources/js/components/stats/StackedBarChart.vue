<script setup lang="ts">
import type { ChartSeries } from '~/components/stats/ChartFrame.vue'
import ChartFrame from '~/components/stats/ChartFrame.vue'
import { chartScale } from '~/lib/chart-scale'

/**
 * Bars over time, each split into the series stacked from the zero line in
 * the order given: how much there was and what it was made of. A 2px gap in
 * the card's tone separates the parts, the top end is rounded, and a bar is
 * never wider than 24px. See `ChartFrame` for the legend, the axes and the
 * keyboard.
 */
const props = defineProps<{
  label: string
  steps: string[]
  titles?: string[]
  series: ChartSeries[]
  format: (value: number) => string
  tickFormat?: (value: number) => string
  height?: number
}>()

const columns = computed(() =>
  props.steps.map((_, index) => {
    const parts = props.series
      .map((entry) => ({ key: entry.key, color: entry.color, value: entry.values[index] ?? 0 }))
      .filter((part) => part.value > 0)
    return { index, parts, total: parts.reduce((sum, part) => sum + part.value, 0) }
  })
)

// Whole things are counted, so no tick lands on a fraction.
const scale = computed(() =>
  chartScale(0, Math.max(1, ...columns.value.map((column) => column.total)), 4, 1)
)
</script>

<template>
  <ChartFrame
    v-slot="{ hovered, level }"
    :label="label"
    :steps="steps"
    :titles="titles"
    :series="series"
    :scale="scale"
    :format="format"
    :tick-format="tickFormat"
    :height="height"
    bands
  >
    <div
      class="absolute inset-0 flex"
      aria-hidden="true"
    >
      <div
        v-for="column in columns"
        :key="column.index"
        class="relative min-w-0 flex-1 rounded-sm motion-safe:transition-colors motion-safe:duration-100"
        :class="hovered === column.index && 'bg-fill'"
      >
        <div
          class="absolute inset-x-[14%] bottom-0 mx-auto flex max-w-6 flex-col-reverse gap-0.5"
          :style="{ height: `${level(column.total)}%` }"
        >
          <span
            v-for="(part, position) in column.parts"
            :key="part.key"
            class="min-h-px"
            :class="position === column.parts.length - 1 && 'rounded-t-sm'"
            :style="{ flex: `${part.value} 1 0`, background: part.color }"
          />
        </div>
      </div>
    </div>
  </ChartFrame>
</template>
