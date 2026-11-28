import { cva, type VariantProps } from 'class-variance-authority'

export const buttonVariants = cva(
  'cursor-pointer shrink-0 inline-flex items-center justify-center gap-2 whitespace-nowrap font-medium transition-colors duration-200 ease-butter focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:pointer-events-none disabled:opacity-50 [&_svg]:pointer-events-none [&_svg]:size-4 [&_svg]:shrink-0',
  {
    variants: {
      variant: {
        // Filled, never outlined: a control at rest is `fill`, one step up on hover.
        default: 'bg-fill text-primary hover:bg-fill-strong data-[state=open]:bg-fill-strong',
        input: 'bg-input text-primary hover:bg-fill-strong data-[state=open]:bg-fill-strong',
        primary: 'bg-primary text-primary-foreground hover:bg-primary/85',
        accent: 'bg-accent text-accent-foreground hover:bg-accent-hover',
        destructive:
          'bg-destructive-background/20 text-destructive hover:bg-destructive-background/30',
        warning: 'bg-warning-background/20 text-warning hover:bg-warning-background/30',
        ai: 'bg-ai-background/20 text-ai hover:bg-ai-background/30',
        // The one outlined control: it adds something rather than showing state.
        outline:
          'bg-transparent text-muted shadow-[inset_0_0_0_1px_var(--color-fill-strong)] hover:bg-fill hover:text-primary',
        ghost: 'hover:bg-fill data-[state=open]:bg-fill',
        link: 'text-primary underline-offset-4 hover:underline !px-0',
      },
      size: {
        default: 'h-9 px-4 rounded-control',
        xs: 'h-7 rounded-md px-2 text-xs',
        sm: 'h-8 rounded-lg px-3 text-sm',
        lg: 'h-10 rounded-control px-6',
        icon: 'size-9 rounded-control',
        toolbar: 'size-7 rounded-md px-2 text-xs',
      },
    },
    defaultVariants: {
      variant: 'default',
      size: 'default',
    },
  }
)

export type ButtonVariants = VariantProps<typeof buttonVariants>
