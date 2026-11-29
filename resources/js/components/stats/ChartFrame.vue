<script setup lang="ts">
import { useElementSize } from '@vueuse/core'

import type { ChartScale } from '~/lib/chart-scale'
import { scalePosition } from '~/lib/chart-scale'
import { useI18n } from '~/plugins/i18n'

/**
 * What every chart over time shares, so the bar and the line chart only draw
 * their marks: the legend, the value axis with its grid, the step axis, the
 * pointer and the keyboard, and the same numbers as a table for screen
 * readers.
 *
 * The legend is also the readout. At rest each series shows its figure for
 * the whole period (`summary`); pointing at the plot, or arrowing through it
 * (the plot is one tab stop), swaps in that step's values and names the step
 * at the end of the row. Nothing floats over the marks and nothing moves.
 */
export interface ChartSeries {
  key: string
  label: string
  /** A CSS colour, normally a `--series-*` token. */
  color: string
  /** One value per step, oldest first; `null` where a step has none. */
  values: Array<number | null>
  /** The series' figure for the whole period, already formatted. */
  summary?: string
  /** Drawn dashed: a comparison, not the subject. */
  dashed?: boolean
}

const props = withDefaults(
  defineProps<{
    /** What the chart shows, for screen readers and the table caption. */
    label: string
    /** The name of each step on the axis, oldest first. */
    steps: string[]
    /** Longer names for the readout and the table, a week's range for example; `steps` when left out. */
    titles?: string[]
    series: ChartSeries[]
    scale: ChartScale
    format: (value: number) => string
    /** Shorter numbers for the axis; `format` when left out. */
    tickFormat?: (value: number) => string
    /** Steps are bands (bars) rather than points on a line. */
    bands?: boolean
    /** Plot height in pixels. */
    height?: number
  }>(),
  { titles: undefined, tickFormat: undefined, bands: false, height: 208 }
)

const { t } = useI18n()

const count = computed(() => props.steps.length)

/** Where a step sits on the plot, in percent from the left. */
const left = (index: number) => {
  if (props.bands) return ((index + 0.5) / count.value) * 100
  return count.value > 1 ? (index / (count.value - 1)) * 100 : 50
}
const level = (value: number) => scalePosition(props.scale, value)
const tick = (value: number) => (props.tickFormat ?? props.format)(value)
const title = (index: number) => props.titles?.[index] ?? props.steps[index] ?? ''

const plot = useTemplateRef<HTMLElement>('plot')
const { width } = useElementSize(plot)
const hovered = ref<number | null>(null)

/** As many step names as fit side by side, evenly spread, the last step always among them. */
const axis = computed(() => {
  const last = count.value - 1
  if (last < 0) return []
  const widest = Math.max(...props.steps.map((step) => step.length)) * 8 + 24
  const fit = Math.max(2, Math.floor((width.value || 320) / widest))
  const every = Math.max(1, Math.ceil(count.value / fit))
  const marks: number[] = []
  for (let index = last; index >= 0; index -= every) marks.unshift(index)
  // The first and the last name stay inside the plot: a band's name is set
  // against the band's outer edge there, a point's against the plot's.
  return marks.map((index) => {
    const edge = index === 0 ? 'first' : index === last ? 'last' : null
    const centre = left(index)
    const half = props.bands ? 50 / count.value : 0
    return {
      index,
      label: props.steps[index],
      at: edge === 'first' ? centre - half : edge === 'last' ? centre + half : centre,
      align: edge === 'first' ? '' : edge === 'last' ? '-translate-x-full' : '-translate-x-1/2',
    }
  })
})

function point(event: PointerEvent) {
  const box = plot.value?.getBoundingClientRect()
  if (!box || count.value === 0) return
  const ratio = (event.clientX - box.left) / box.width
  const index = props.bands
    ? Math.floor(ratio * count.value)
    : Math.round(ratio * (count.value - 1))
  hovered.value = Math.max(0, Math.min(count.value - 1, index))
}

function step(delta: number) {
  if (count.value === 0) return
  const from = hovered.value ?? (delta > 0 ? -1 : count.value)
  hovered.value = Math.max(0, Math.min(count.value - 1, from + delta))
}

const valueAt = (entry: ChartSeries, index: number) => {
  const value = entry.values[index] ?? null
  return value === null ? '–' : props.format(value)
}

/** What a screen reader hears while arrowing through the plot. */
const spoken = computed(() => {
  if (hovered.value === null) return ''
  const index = hovered.value
  return `${title(index)}: ${props.series.map((entry) => `${entry.label} ${valueAt(entry, index)}`).join(', ')}`
})
</script>

<template>
  <figure class="m-0">
    <figcaption class="sr-only">{{ label }}</figcaption>
    <div
      class="mb-3 flex min-h-5 flex-wrap items-center gap-x-4 gap-y-1 text-sm text-muted select-none"
      aria-hidden="true"
    >
      <span
        v-for="entry in series"
        :key="entry.key"
        class="flex min-w-0 items-center gap-1.5"
      >
        <span
          v-if="bands"
          class="size-2.5 shrink-0 rounded-[3px]"
          :style="{ background: entry.color }"
        />
        <span
          v-else
          class="h-0 w-4 shrink-0 border-t-2"
          :class="entry.dashed ? 'border-dashed' : 'border-solid'"
          :style="{ borderColor: entry.color }"
        />
        <span class="truncate">{{ entry.label }}</span>
        <span class="font-semibold text-primary tabular-nums">
          {{ hovered === null ? entry.summary : valueAt(entry, hovered) }}
        </span>
      </span>
      <span class="ml-auto tabular-nums">{{ hovered === null ? '' : title(hovered) }}</span>
    </div>

    <div class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-3">
      <div
        class="relative min-w-6 text-right text-sm text-muted tabular-nums select-none"
        :style="{ height: `${height}px` }"
        aria-hidden="true"
      >
        <span class="invisible block h-0 overflow-hidden whitespace-nowrap">
          {{ scale.ticks.map(tick).reduce((a, b) => (b.length > a.length ? b : a), '') }}
        </span>
        <span
          v-for="value in scale.ticks"
          :key="value"
          class="absolute right-0 block translate-y-1/2 leading-none whitespace-nowrap"
          :style="{ bottom: `${level(value)}%` }"
        >
          {{ tick(value) }}
        </span>
      </div>
      <div
        ref="plot"
        tabindex="0"
        role="group"
        :aria-label="t('stats.chart.keyboard', { label })"
        class="relative touch-pan-y rounded-sm focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-ring"
        :style="{ height: `${height}px` }"
        @pointermove="point"
        @pointerleave="hovered = null"
        @blur="hovered = null"
        @keydown.right.prevent="step(1)"
        @keydown.left.prevent="step(-1)"
        @keydown.home.prevent="hovered = 0"
        @keydown.end.prevent="hovered = count - 1"
        @keydown.esc="hovered = null"
      >
        <span
          v-for="value in scale.ticks"
          :key="value"
          class="absolute inset-x-0 border-t border-series-grid"
          :style="{ bottom: `${level(value)}%` }"
          aria-hidden="true"
        />
        <slot
          :hovered="hovered"
          :left="left"
          :level="level"
        />
      </div>
      <span />
      <div
        class="relative mt-2 h-5 text-sm text-muted tabular-nums select-none"
        aria-hidden="true"
      >
        <span
          v-for="mark in axis"
          :key="mark.index"
          class="absolute whitespace-nowrap"
          :class="mark.align"
          :style="{ left: `${mark.at}%` }"
        >
          {{ mark.label }}
        </span>
      </div>
    </div>

    <p
      class="sr-only"
      aria-live="polite"
    >
      {{ spoken }}
    </p>
    <table class="sr-only">
      <caption>
        {{
          label
        }}
      </caption>
      <thead>
        <tr>
          <th scope="col">{{ t('stats.chart.period') }}</th>
          <th
            v-for="entry in series"
            :key="entry.key"
            scope="col"
          >
            {{ entry.label }}
          </th>
        </tr>
      </thead>
      <tbody>
        <tr
          v-for="(_, index) in steps"
          :key="index"
        >
          <th scope="row">{{ title(index) }}</th>
          <td
            v-for="entry in series"
            :key="entry.key"
          >
            {{ valueAt(entry, index) }}
          </td>
        </tr>
      </tbody>
    </table>
  </figure>
</template>
