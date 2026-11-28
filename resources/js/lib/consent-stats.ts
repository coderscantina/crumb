/**
 * Reading `consentRecords.stats`: totals, rates and the steps a period is
 * drawn in. Pure, so every panel works the same numbers out the same way.
 */
export const STATS_PERIODS = [7, 30, 90, 365] as const
export type StatsPeriod = (typeof STATS_PERIODS)[number]

/** Whose statistics: one project's, one client's, or the whole team's when both are null. */
export type StatsScope = Pick<App.Data.ConsentStatsArgs, 'projectId' | 'clientId'>

export interface ConsentTotals {
  records: number
  /** Accepted everything they were asked. */
  accepted: number
  /** Rejected everything they were asked. */
  rejected: number
  /** Came with a Global Privacy Control signal. */
  gpc: number
}

/** One bar or point of a chart: a day, or a week of a longer period. */
export interface ConsentStep {
  from: Date
  to: Date
  current: ConsentTotals
  previous: ConsentTotals
}

const DAY = 86_400_000

const sum = (values: number[], from = 0, to = values.length) => {
  let total = 0
  for (let index = from; index < to; index++) total += values[index] ?? 0
  return total
}

const slice = (series: App.Data.ConsentSeriesData, from: number, to: number): ConsentTotals => ({
  records: sum(series.records, from, to),
  accepted: sum(series.accepted, from, to),
  rejected: sum(series.rejected, from, to),
  gpc: sum(series.gpc, from, to),
})

export const totalsOf = (series: App.Data.ConsentSeriesData): ConsentTotals =>
  slice(series, 0, series.records.length)

/** The share that accepted at least one thing, `null` when there was no choice at all. */
export const optInRate = (totals: Pick<ConsentTotals, 'records' | 'rejected'>) =>
  totals.records === 0 ? null : (totals.records - totals.rejected) / totals.records

export const rejectRate = (totals: Pick<ConsentTotals, 'records' | 'rejected'>) =>
  totals.records === 0 ? null : totals.rejected / totals.records

export const gpcShare = (totals: Pick<ConsentTotals, 'records' | 'gpc'>) =>
  totals.records === 0 ? null : totals.gpc / totals.records

/** Chose per category: neither accepted nor rejected everything. */
export const customChoices = (totals: ConsentTotals) =>
  totals.records - totals.accepted - totals.rejected

/** A UTC day of the period, counted from its first day. */
export const dayAt = (from: string, offset: number) =>
  new Date(new Date(`${from}T00:00:00Z`).getTime() + offset * DAY)

/**
 * The period in steps, oldest first: days up to a month, whole weeks beyond,
 * counted back from today so the last step ends on it. Days that do not fill
 * a first week are left out of the steps (the totals still count them).
 */
export function stepsOf(stats: App.Data.ConsentStatsData): ConsentStep[] {
  const length = stats.days <= 30 ? 1 : 7
  const steps: ConsentStep[] = []
  for (let end = stats.days; end - length >= 0; end -= length) {
    steps.unshift({
      from: dayAt(stats.from, end - length),
      to: dayAt(stats.from, end - 1),
      current: slice(stats.current, end - length, end),
      previous: slice(stats.previous, end - length, end),
    })
  }
  return steps
}

export const isStatsPeriod = (value: unknown): value is StatsPeriod =>
  STATS_PERIODS.some((period) => period === value)
