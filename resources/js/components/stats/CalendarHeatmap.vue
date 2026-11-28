<script setup lang="ts">
import { useElementSize } from '@vueuse/core'

import { useI18n } from '~/plugins/i18n'

/**
 * Days as a calendar: one column per week from Monday to Sunday, one cell
 * per day, darker the more happened that day, in five steps of one colour.
 * It shows what a line cannot: weekdays against weekends, and the weeks
 * something changed. The cell size is a whole number of pixels worked out
 * from the width, at most 18px; below 10px the grid scrolls sideways and
 * starts at its newest end.
 *
 * One tab stop: the arrow keys walk the days, and the day under the pointer
 * or the keyboard is named with its value above the grid.
 */
const props = defineProps<{
  /** What the cells count, for screen readers. */
  label: string
  /** The first day, `YYYY-MM-DD`. */
  from: string
  /** One value per day from `from` on. */
  values: number[]
  /** A day's value in words: "1,204 choices". */
  format: (value: number) => string
  /** A day's date in words: "Mon, 23 Nov 2026". */
  formatDay: (day: Date) => string
  /** A month's short name: "Nov". */
  formatMonth: (day: Date) => string
  /** A weekday's short name: "Mon". */
  formatWeekday: (day: Date) => string
  /** What the line above the grid says while no day is pointed at: the total, for example. */
  summary?: string
}>()

const { t } = useI18n()

const DAY = 86_400_000
const GAP = 3
const LABELS = 36

// Sequential, one hue, mixed into the card so it steps light to dark in
// light mode and dark to bright in dark mode.
const LEVELS = [
  'var(--color-fill)',
  'color-mix(in oklab, var(--series-1) 28%, var(--color-panel))',
  'color-mix(in oklab, var(--series-1) 50%, var(--color-panel))',
  'color-mix(in oklab, var(--series-1) 74%, var(--color-panel))',
  'var(--series-1)',
]

const start = computed(() => new Date(`${props.from}T00:00:00Z`))
const max = computed(() => Math.max(1, ...props.values))
const levelOf = (value: number) =>
  value <= 0 ? 0 : Math.min(4, Math.ceil((value / max.value) * 4))

interface Cell {
  /** Index into `values`, or `null` for the padding before the first and after the last day. */
  index: number | null
  day: Date
}

const weeks = computed(() => {
  // Monday is the first row: getUTCDay() counts from Sunday.
  const lead = (start.value.getUTCDay() + 6) % 7
  const cells: Cell[] = []
  for (let slot = 0; slot < lead + props.values.length; slot++) {
    const index = slot - lead
    cells.push({
      index: index < 0 ? null : index,
      day: new Date(start.value.getTime() + index * DAY),
    })
  }
  const columns: Cell[][] = []
  for (let slot = 0; slot < cells.length; slot += 7) columns.push(cells.slice(slot, slot + 7))
  return columns
})

/** A month's name over the first column that starts in it, unless the next one follows too closely. */
const months = computed(() => {
  const names = weeks.value.map((week, column) => {
    const first = week.find((cell) => cell.index !== null)?.day
    const before = weeks.value[column - 1]?.find((cell) => cell.index !== null)?.day
    return first && (!before || before.getUTCMonth() !== first.getUTCMonth())
      ? props.formatMonth(first)
      : null
  })
  return names.map((name, column) =>
    name !== null && names.slice(column + 1, column + 3).some((next) => next !== null) ? null : name
  )
})

// 2024-01-01 is a Monday.
const weekdays = Array.from({ length: 7 }, (_, row) =>
  row % 2 === 0 ? props.formatWeekday(new Date(Date.UTC(2024, 0, 1 + row))) : ''
)

const scroller = useTemplateRef<HTMLElement>('scroller')
const { width } = useElementSize(scroller)
const size = computed(() => {
  const columns = weeks.value.length || 1
  return Math.min(18, Math.max(10, Math.floor((width.value - LABELS - GAP * columns) / columns)))
})

// The newest weeks are the ones to see when the grid is wider than its box.
watch(
  [size, () => weeks.value.length],
  () => nextTick(() => scroller.value?.scrollTo({ left: scroller.value.scrollWidth })),
  { immediate: true, flush: 'post' }
)

const active = ref<number | null>(null)

function move(delta: number) {
  const last = props.values.length - 1
  if (last < 0) return
  active.value = Math.max(0, Math.min(last, (active.value ?? last) + delta))
}

const readout = computed(() => {
  if (active.value === null) return null
  const day = new Date(start.value.getTime() + active.value * DAY)
  return { day: props.formatDay(day), value: props.format(props.values[active.value] ?? 0) }
})
</script>

<template>
  <div class="grid grid-cols-[minmax(0,1fr)] gap-2 select-none">
    <p
      class="flex h-5 items-baseline gap-2 text-sm whitespace-nowrap text-muted tabular-nums"
      aria-live="polite"
    >
      <template v-if="readout">
        <span class="font-semibold text-primary">{{ readout.value }}</span>
        <span class="truncate">{{ readout.day }}</span>
      </template>
      <span
        v-else
        class="min-w-0 truncate"
        >{{ summary }}</span
      >
    </p>
    <div
      ref="scroller"
      class="scrollbar-none overflow-x-auto"
    >
      <div
        tabindex="0"
        role="group"
        :aria-label="t('stats.chart.keyboard', { label })"
        class="grid w-max rounded-sm focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-ring"
        :style="{
          gap: `${GAP}px`,
          gridTemplateColumns: `${LABELS - GAP}px repeat(${weeks.length}, ${size}px)`,
          gridTemplateRows: `1.25rem repeat(7, ${size}px)`,
          gridAutoFlow: 'column',
        }"
        @pointerleave="active = null"
        @blur="active = null"
        @keydown.right.prevent="move(7)"
        @keydown.left.prevent="move(-7)"
        @keydown.down.prevent="move(1)"
        @keydown.up.prevent="move(-1)"
        @keydown.home.prevent="active = 0"
        @keydown.end.prevent="active = values.length - 1"
        @keydown.esc="active = null"
      >
        <!-- The weekday names stay in place while the weeks scroll under them. -->
        <span
          class="sticky left-0 bg-panel"
          aria-hidden="true"
        />
        <span
          v-for="(weekday, row) in weekdays"
          :key="`weekday-${row}`"
          class="sticky left-0 flex items-center bg-panel text-sm leading-none text-muted"
          aria-hidden="true"
        >
          {{ weekday }}
        </span>
        <template
          v-for="(week, column) in weeks"
          :key="column"
        >
          <span
            class="relative"
            aria-hidden="true"
          >
            <span
              v-if="months[column]"
              class="absolute top-0 left-0 text-sm leading-none whitespace-nowrap text-muted"
            >
              {{ months[column] }}
            </span>
          </span>
          <span
            v-for="(cell, row) in week"
            :key="row"
            class="rounded-[3px] ring-1 ring-border/70 ring-inset"
            :class="[
              cell.index === null && 'invisible',
              cell.index !== null && active === cell.index && 'outline-2 outline-primary',
            ]"
            :style="{ background: LEVELS[levelOf(values[cell.index ?? -1] ?? 0)] }"
            aria-hidden="true"
            @pointerenter="active = cell.index"
          />
        </template>
      </div>
    </div>
    <div
      class="flex items-center justify-end gap-1 text-sm text-muted"
      aria-hidden="true"
    >
      <span class="mr-1">{{ t('stats.heatmap.less') }}</span>
      <span
        v-for="(background, level) in LEVELS"
        :key="level"
        class="size-3 rounded-[3px] ring-1 ring-border/70 ring-inset"
        :style="{ background }"
      />
      <span class="ml-1">{{ t('stats.heatmap.more') }}</span>
    </div>
  </div>
</template>
