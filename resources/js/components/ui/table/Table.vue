<script setup lang="ts">
import type { HTMLAttributes } from 'vue'

import { cn } from '~/lib/utils'

/**
 * A list at 14px. `page` is a table that owns its width: it sits straight on
 * the paper, its header a quiet row over a stronger rule and its rows divided
 * by hairlines, with one hairline closing it; on a phone its rows stack into
 * records. `boxed` is a table inside something else, a panel or a field
 * editor, drawn in its own hairline box and never stacked. Neither is put
 * inside a `Card`: that is a box inside a box.
 */
const props = withDefaults(
  defineProps<{
    class?: HTMLAttributes['class']
    /** The accessible name. A table without one is "table" to a screen reader. */
    label?: string
    variant?: 'page' | 'boxed'
  }>(),
  {
    class: undefined,
    label: undefined,
    variant: 'page',
  }
)
</script>

<template>
  <div
    class="overflow-hidden"
    :class="
      variant === 'page'
        ? 'border-b border-border'
        : 'rounded-panel border border-panel-border bg-panel'
    "
  >
    <div class="scroll-fade-x relative w-full">
      <table
        role="table"
        :aria-label="label"
        :class="
          cn('w-full caption-bottom text-list', variant === 'page' && 'table-stacked', props.class)
        "
      >
        <slot />
      </table>
    </div>
  </div>
</template>
