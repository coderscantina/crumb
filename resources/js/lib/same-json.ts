/** Deep equality for form fields that hold lists or objects (useReactiveForm's `equals`). */
export const sameJson = (a: unknown, b: unknown): boolean =>
  JSON.stringify(a ?? null) === JSON.stringify(b ?? null)
