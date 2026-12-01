import type { InjectionKey } from 'vue'

const SHEET: InjectionKey<true> = Symbol('stat-sheet')

/**
 * A page of statistics laid out as one sheet (the dashboard, a project's
 * statistics) calls `provideStatSheet()`; every `StatPanel` below it then
 * drops its card for a hairline above and a 13px heading on the paper.
 */
export const provideStatSheet = (): void => provide(SHEET, true)

/** Whether the panel sits on a sheet rather than standing as a card. */
export const useStatSheet = (): boolean => inject(SHEET, false)
