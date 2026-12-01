<script setup lang="ts">
import type { HTMLAttributes } from 'vue'

import { cn } from '~/lib/utils'

/**
 * The column row. A fill one step off the table's own surface, closed by a
 * stronger rule: enough to read as a header against the table's border
 * without the shouting of a dark bar. The row takes no hover, because it is
 * not a record.
 */
const props = defineProps<{
  class?: HTMLAttributes['class']
}>()
</script>

<template>
  <thead
    role="rowgroup"
    :class="
      cn('border-b border-border-strong [&_tr]:border-b-0 [&_tr:hover]:bg-transparent', props.class)
    "
  >
    <slot />
  </thead>
</template>
