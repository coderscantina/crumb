<script setup lang="ts">
import type { HTMLAttributes } from 'vue'

import { useStatSheet } from '~/composables/useStatSheet'
import { cn } from '~/lib/utils'

/**
 * A block of statistics: one header row that holds the title, a short muted
 * note and controls at the right end, so every block starts on the same
 * line. Charts, lists and figures all sit in one of these.
 *
 * On its own it is a card: the panel rung with a hairline. On a sheet
 * (`provideStatSheet`) it is a section of the paper: a hairline above and a
 * 13px heading, with its content on the page's own edges.
 */
const props = defineProps<{
  title: string
  /** Short context after the title, for example "12 months". */
  meta?: string
  class?: HTMLAttributes['class']
}>()

const id = useId()
const sheet = useStatSheet()
</script>

<template>
  <section
    :aria-labelledby="id"
    :class="
      cn(
        '@container flex min-w-0 flex-col',
        sheet ? 'border-t border-border' : 'rounded-panel border border-panel-border bg-panel',
        props.class
      )
    "
    :data-sheet="sheet || undefined"
  >
    <header
      class="flex shrink-0 flex-wrap items-center gap-x-2.5 gap-y-1 select-none"
      :class="sheet ? 'min-h-13 py-1.5' : 'min-h-13 py-2 pr-3 pl-4.5'"
    >
      <h2
        :id="id"
        class="min-w-0 truncate"
        :class="sheet ? 'text-sm font-medium text-muted' : 'text-base font-semibold text-primary'"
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
    <div
      class="min-w-0 flex-1"
      :class="!sheet && 'px-4.5 pb-4.5'"
    >
      <slot />
    </div>
  </section>
</template>
