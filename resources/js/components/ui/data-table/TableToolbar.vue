<script setup lang="ts">
/**
 * The row above a list. The lead slot (segments, a title) holds the left; the
 * search field and the actions take the rest of the row and never less than
 * 18rem, which keeps the filter input wide enough to build a chip in. Below
 * that the two halves wrap, and on a phone each takes a row of its own.
 *
 * It wraps rather than scrolls, because a control that has scrolled out of a
 * toolbar is a control nobody finds. On a phone the two halves stack and each
 * takes the full width.
 */
</script>

<template>
  <div class="flex flex-wrap items-center justify-between gap-2">
    <div
      v-if="$slots.lead"
      class="flex min-w-0 shrink-0 items-center gap-2"
    >
      <slot name="lead" />
    </div>

    <div class="flex min-w-0 flex-1 items-center gap-2 max-sm:basis-full sm:basis-72">
      <div class="min-w-0 flex-1">
        <slot />
      </div>

      <div class="flex shrink-0 items-center gap-1.5">
        <slot name="actions" />
      </div>
    </div>
  </div>
</template>
