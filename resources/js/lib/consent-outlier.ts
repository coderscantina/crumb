import { optInRate } from '~/lib/consent-stats'

/** Fewer choices than this in the period say nothing about a banner's rate. */
export const OUTLIER_MIN_CHOICES = 100

/**
 * The project whose opt-in rate is lowest, which is also the one whose
 * reject rate is highest. Only projects with at least `minimum` choices in
 * the period compete. `null` when fewer than two projects have any choices,
 * so there is nothing to compare; `'too-few'` when they do, but fewer than
 * two reach the minimum.
 */
export const pickOutlier = <T extends { records: number; rejected: number }>(
  projects: readonly T[],
  minimum = OUTLIER_MIN_CHOICES
): T | 'too-few' | null => {
  if (projects.filter((project) => project.records > 0).length < 2) return null
  const comparable = projects.filter((project) => project.records >= minimum)
  if (comparable.length < 2) return 'too-few'
  return comparable.toSorted((a, b) => (optInRate(a) ?? 0) - (optInRate(b) ?? 0))[0] ?? null
}
