<script setup lang="ts">
import Icon from '~/components/Icon.vue'

/**
 * The one way a change against the period before is shown: an arrow and the
 * signed amount. The colour follows what the change means, not its direction:
 * green when it is good, red when it is bad (`good` says which way that is),
 * and muted when it is neither or too small to matter. No change shows
 * nothing.
 */
const props = withDefaults(
  defineProps<{
    /** The signed change; only its sign is read. */
    value: number
    /** The amount without its sign, formatted: "12%", "2.1 pts". */
    label: string
    /** Which direction is good news. */
    good?: 'up' | 'down' | 'neither'
    /** A change too small to colour. */
    slight?: boolean
    /** What it is compared with, as a tooltip and for screen readers. */
    title?: string
  }>(),
  { good: 'neither', slight: false, title: undefined }
)

const rising = computed(() => props.value > 0)
const tone = computed(() => {
  if (props.good === 'neither' || props.slight) return 'text-muted'
  return rising.value === (props.good === 'up') ? 'text-success' : 'text-destructive'
})
</script>

<template>
  <span
    v-if="value !== 0"
    class="inline-flex shrink-0 items-center gap-0.5 text-sm font-semibold whitespace-nowrap tabular-nums"
    :class="tone"
    :title="title"
  >
    <Icon
      :name="rising ? 'lucide:arrow-up' : 'lucide:arrow-down'"
      size="14"
      aria-hidden="true"
    />
    {{ rising ? '+' : '−' }}{{ label }}
    <span
      v-if="title"
      class="sr-only"
      >{{ title }}</span
    >
  </span>
</template>
