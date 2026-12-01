<script setup lang="ts">
/**
 * A small line under a figure: one value per step, oldest first, with gaps
 * where a step has none, drawn as a plain 1.5px ink line with no fill.
 * Decoration for the figure above it, so it is hidden from screen readers;
 * pointing at it reports the step through `hover`, and the tile says that
 * step's value in words. `fromZero` keeps zero at the bottom, for counts;
 * otherwise the line spans its own range.
 */
const props = defineProps<{
  values: Array<number | null>
  fromZero?: boolean
}>()
const emit = defineEmits<{ hover: [index: number | null] }>()

const W = 120
const H = 32
const PAD = 2
const active = ref<number | null>(null)

interface Point {
  x: number
  y: number
}

const geometry = computed(() => {
  const present = props.values.filter((value): value is number => value !== null)
  if (present.length === 0) return null
  const min = props.fromZero ? 0 : Math.min(...present)
  const max = Math.max(...present)
  const span = max - min
  const step = (W - PAD * 2) / Math.max(props.values.length - 1, 1)
  const flat = props.fromZero ? H - PAD : H / 2
  const points = props.values.map((value, index): Point | null =>
    value === null
      ? null
      : {
          x: PAD + index * step,
          y: span === 0 ? flat : PAD + (1 - (value - min) / span) * (H - PAD * 2),
        }
  )
  const runs: Point[][] = []
  let run: Point[] = []
  for (const point of points) {
    if (point) {
      run.push(point)
    } else if (run.length > 0) {
      runs.push(run)
      run = []
    }
  }
  if (run.length > 0) runs.push(run)

  const path = (entry: Point[]) =>
    `M${entry.map((point) => `${point.x.toFixed(1)} ${point.y.toFixed(1)}`).join('L')}`

  return { step, line: runs.map(path).join('') }
})

function point(event: PointerEvent) {
  if (!geometry.value || !(event.currentTarget instanceof SVGElement)) return
  const box = event.currentTarget.getBoundingClientRect()
  const x = ((event.clientX - box.left) / box.width) * W
  const index = Math.round((x - PAD) / geometry.value.step)
  active.value = Math.max(0, Math.min(props.values.length - 1, index))
  emit('hover', active.value)
}

function leave() {
  active.value = null
  emit('hover', null)
}
</script>

<template>
  <svg
    v-if="geometry"
    :viewBox="`0 0 ${W} ${H}`"
    preserveAspectRatio="none"
    aria-hidden="true"
    class="block h-8 w-full touch-pan-y overflow-visible"
    @pointermove="point"
    @pointerleave="leave"
  >
    <path
      :d="geometry.line"
      fill="none"
      stroke="var(--series-1)"
      stroke-width="1.5"
      stroke-linecap="round"
      stroke-linejoin="round"
      vector-effect="non-scaling-stroke"
    />
    <line
      v-if="active !== null"
      :x1="PAD + active * geometry.step"
      :x2="PAD + active * geometry.step"
      y1="0"
      :y2="H"
      class="stroke-border-strong"
      stroke-width="1"
      vector-effect="non-scaling-stroke"
    />
  </svg>
  <div
    v-else
    class="h-8"
    aria-hidden="true"
  />
</template>
