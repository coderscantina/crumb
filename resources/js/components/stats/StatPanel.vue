<script setup lang="ts">
import type { HTMLAttributes } from 'vue'

import { cn } from '~/lib/utils'

/**
 * A block of the dashboard: the card rung with a hairline and one header
 * row that holds the title, a short muted note and controls at the right
 * end. Charts, lists and figures all sit in one of these, so every block
 * starts on the same line.
 */
const props = defineProps<{
  title: string
  /** Short context after the title, for example "12 months". */
  meta?: string
  class?: HTMLAttributes['class']
}>()

const id = useId()
</script>

<template>
  <section
    :aria-labelledby="id"
    :class="
      cn(
        '@container flex min-w-0 flex-col rounded-panel border border-panel-border bg-panel',
        props.class
      )
    "
  >
    <header
      class="flex min-h-13 shrink-0 flex-wrap items-center gap-x-2.5 gap-y-1 py-2 pr-3 pl-4.5 select-none"
    >
      <h2
        :id="id"
        class="min-w-0 truncate text-base font-semibold text-primary"
      >
        {{ title }}
      </h2>
      <span
        v-if="meta"
        class="min-w-0 shrink-[100] truncate text-sm text-muted tabular-nums"
      >
        {{ meta }}
      </span>
      <div
        v-if="$slots.actions"
        class="ml-auto flex min-w-0 items-center gap-2"
      >
        <slot name="actions" />
      </div>
    </header>
    <div class="min-w-0 flex-1 px-4.5 pb-4.5">
      <slot />
    </div>
  </section>
</template>
