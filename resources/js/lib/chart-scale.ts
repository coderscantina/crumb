/** A value axis with round ticks from the top down. */
export interface ChartScale {
  top: number
  bottom: number
  ticks: number[]
}

/** The smallest of 1, 2, 2.5 and 5 times a power of ten at or above `value`. */
const niceStep = (value: number) => {
  const magnitude = 10 ** Math.floor(Math.log10(value))
  return ([1, 2, 2.5, 5, 10].find((step) => step * magnitude >= value) ?? 10) * magnitude
}

/**
 * A scale that holds `low` to `high` on round numbers, about `steps` ticks
 * apart. Counts start at zero (`low` 0) and never use a step below `minStep`,
 * so a chart of whole things has no half ticks.
 */
export function chartScale(low: number, high: number, steps = 4, minStep = 0): ChartScale {
  const span = high - low
  const step = Math.max(span > 0 ? niceStep(span / steps) : 1, minStep || Number.EPSILON)
  const bottom = Math.floor(low / step) * step
  const top = Math.max(bottom + step, Math.ceil(high / step) * step)
  const ticks: number[] = []
  for (let tick = top; tick >= bottom - step / 2; tick -= step) {
    ticks.push(Math.round(tick * 1e6) / 1e6)
  }
  return { top, bottom, ticks }
}

/** Where `value` sits on the scale, in percent from the bottom. */
export const scalePosition = (scale: ChartScale, value: number) =>
  ((Math.min(Math.max(value, scale.bottom), scale.top) - scale.bottom) /
    (scale.top - scale.bottom)) *
  100
