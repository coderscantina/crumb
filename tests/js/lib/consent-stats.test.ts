import { describe, expect, it } from 'vitest'

import { chartScale, scalePosition } from '~/lib/chart-scale'
import { customChoices, optInRate, rejectRate, stepsOf, totalsOf } from '~/lib/consent-stats'

const series = (records: number[], rejected: number[] = []): App.Data.ConsentSeriesData => ({
  records,
  accepted: records.map(() => 0),
  rejected: records.map((_, day) => rejected[day] ?? 0),
  gpc: records.map(() => 0),
})

const stats = (days: 7 | 30 | 90 | 365, records: number[]): App.Data.ConsentStatsData => ({
  from: '2026-11-01',
  days,
  countedUntil: null,
  current: series(records),
  previous: series(records.map((count) => count * 2)),
  categories: [],
  modes: [],
  regions: [],
  browsers: [],
})

describe('consent statistics', () => {
  it('reads the rates off the totals, and none without a choice', () => {
    const totals = totalsOf({ records: [6, 4], accepted: [3, 2], rejected: [2, 1], gpc: [1, 0] })

    expect(totals).toEqual({ records: 10, accepted: 5, rejected: 3, gpc: 1 })
    expect(optInRate(totals)).toBe(0.7)
    expect(rejectRate(totals)).toBe(0.3)
    expect(customChoices(totals)).toBe(2)
    expect(optInRate({ records: 0, rejected: 0 })).toBeNull()
  })

  it('draws up to a month day by day', () => {
    const steps = stepsOf(stats(7, [1, 2, 3, 4, 5, 6, 7]))

    expect(steps.map((step) => step.current.records)).toEqual([1, 2, 3, 4, 5, 6, 7])
    expect(steps.map((step) => step.previous.records)).toEqual([2, 4, 6, 8, 10, 12, 14])
    expect(steps[0]?.from.toISOString()).toBe('2026-11-01T00:00:00.000Z')
    expect(steps[6]?.to.toISOString()).toBe('2026-11-07T00:00:00.000Z')
  })

  it('draws a longer period in whole weeks that end today', () => {
    const steps = stepsOf(
      stats(
        90,
        Array.from({ length: 90 }, () => 1)
      )
    )

    // 90 days are twelve whole weeks and six days: the six oldest are not drawn.
    expect(steps).toHaveLength(12)
    expect(steps.every((step) => step.current.records === 7)).toBe(true)
    expect(steps[0]?.from.toISOString()).toBe('2026-11-07T00:00:00.000Z')
    expect(steps.at(-1)?.to.toISOString()).toBe('2027-01-29T00:00:00.000Z')
  })
})

describe('chart scale', () => {
  it('ends on round numbers with zero as a tick', () => {
    const scale = chartScale(0, 153, 4, 1)

    expect(scale.ticks).toEqual([200, 150, 100, 50, 0])
    expect(scalePosition(scale, 50)).toBe(25)
  })

  it('counts whole things in whole steps', () => {
    expect(chartScale(0, 2, 4, 1).ticks).toEqual([2, 1, 0])
  })
})
