import type { VariantProps } from 'class-variance-authority'
import { cva } from 'class-variance-authority'

export const cardVariants = cva('', {
  variants: {
    variant: {
      none: 'pb-12',
      // A hairline panel on the canvas: the edge does the work, nothing casts a shadow.
      default:
        'rounded-panel p-6 max-sm:px-4 border border-panel-border bg-panel text-card-foreground',
      surface: 'rounded-panel p-6 max-sm:px-4 border border-border bg-surface',
      outline: 'rounded-panel p-6 max-sm:px-4 border border-panel-border bg-panel',
      accent: 'rounded-panel p-6 max-sm:px-4 bg-accent text-accent-foreground',
      warning: 'rounded-panel p-6 max-sm:px-4 bg-warning-background/20 text-warning',
      destructive: 'rounded-panel p-6 max-sm:px-4 bg-destructive-background/20 text-destructive',
      destructiveOutline:
        'rounded-panel p-6 max-sm:px-4 border border-destructive text-destructive',
    },
  },
  defaultVariants: {
    variant: 'default',
  },
})

export type CardVariants = VariantProps<typeof cardVariants>
