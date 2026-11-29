<script setup lang="ts">
import type { ChartSeries } from '~/components/stats/ChartFrame.vue'
import ChartFrame from '~/components/stats/ChartFrame.vue'
import { chartScale } from '~/lib/chart-scale'

/**
 * Lines over time on one shared axis, with gaps where a step has no value.
 * The first solid series is the subject and gets a faint fill; a `dashed`
 * series is a comparison, told apart by its dashes as well as its colour.
 * Counts start at zero; with `fitted` the axis spans the values instead,
 * which is what a rate that moves between 60 and 70 percent needs. See
 * `ChartFrame` for the legend, the axes and the keyboard.
 */
const props = defineProps<{
  label: string
  steps: string[]
  titles?: string[]
  series: ChartSeries[]
  format: (value: number) => string
  tickFormat?: (value: number) => string
  fitted?: boolean
  /** The lowest and highest value the axis may show, for a share: 0 and 1. */
  bounds?: [number, number]
  height?: number
}>()

const scale = computed(() => {
  const values = props.series.flatMap((entry) =>
    entry.values.filter((value): value is number => value !== null)
  )
  if (values.length === 0) return chartScale(props.bounds?.[0] ?? 0, props.bounds?.[1] ?? 1)
  const high = Math.max(...values)
  const low = props.fitted ? Math.min(...values) : 0
  // Room above and below, so a flat line does not sit on the frame.
  const margin = props.fitted ? Math.max((high - low) * 0.15, high * 0.02) : 0
  const clamp = (value: number) =>
    props.bounds ? Math.min(Math.max(value, props.bounds[0]), props.bounds[1]) : value
  return chartScale(clamp(low - margin), clamp(high + margin))
})

type Position = (value: number) => number

/** The runs of consecutive steps that have a value, as SVG paths in a 100 by 100 box. */
function paths(entry: ChartSeries, left: Position, level: Position) {
  const runs: string[][] = []
  let run: string[] = []
  entry.values.forEach((value, index) => {
    if (value === null) {
      if (run.length > 0) runs.push(run)
      run = []
      return
    }
    run.push(`${left(index).toFixed(3)},${(100 - level(value)).toFixed(3)}`)
  })
  if (run.length > 0) runs.push(run)

  return {
    line: runs.map((points) => `M${points.join('L')}`).join(''),
    area: runs
      .filter((points) => points.length > 1)
      .map((points) => {
        const first = points[0]?.split(',')[0]
        const last = points.at(-1)?.split(',')[0]
        return `M${points.join('L')}L${last},100L${first},100Z`
      })
      .join(''),
  }
}

const subject = computed(() => props.series.find((entry) => !entry.dashed)?.key)
const id = useId()
</script>

<template>
  <ChartFrame
    v-slot="{ hovered, left, level }"
    :label="label"
    :steps="steps"
    :titles="titles"
    :series="series"
    :scale="scale"
    :format="format"
    :tick-format="tickFormat"
    :height="height"
  >
    <svg
      class="absolute inset-0 size-full overflow-visible"
      viewBox="0 0 100 100"
      preserveAspectRatio="none"
      aria-hidden="true"
    >
      <defs>
        <linearGradient
          :id="`${id}-fill`"
          x1="0"
          x2="0"
          y1="0"
          y2="1"
        >
          <stop
            offset="0"
            :style="{ stopColor: 'var(--series-1)', stopOpacity: 0.16 }"
          />
          <stop
            offset="1"
            :style="{ stopColor: 'var(--series-1)', stopOpacity: 0 }"
          />
        </linearGradient>
      </defs>
      <template
        v-for="entry in series"
        :key="entry.key"
      >
        <path
          v-if="entry.key === subject"
          :d="paths(entry, left, level).area"
          :fill="`url(#${id}-fill)`"
        />
        <path
          :d="paths(entry, left, level).line"
          fill="none"
          :stroke="entry.color"
          stroke-width="2"
          :stroke-dasharray="entry.dashed ? '5 4' : undefined"
          stroke-linejoin="round"
          stroke-linecap="round"
          vector-effect="non-scaling-stroke"
        />
      </template>
    </svg>
    <template v-if="hovered !== null">
      <span
        class="absolute inset-y-0 border-l border-border-strong"
        :style="{ left: `${left(hovered)}%` }"
        aria-hidden="true"
      />
      <template
        v-for="entry in series"
        :key="entry.key"
      >
        <span
          v-if="entry.values[hovered] != null"
          class="absolute size-2.5 -translate-x-1/2 translate-y-1/2 rounded-full ring-2 ring-panel"
          :style="{
            left: `${left(hovered)}%`,
            bottom: `${level(entry.values[hovered] ?? 0)}%`,
            background: entry.color,
          }"
          aria-hidden="true"
        />
      </template>
    </template>
  </ChartFrame>
</template>
