<script setup lang="ts">
import { useCurrentPageMeta } from '~/composables/usePageMeta'

/**
 * The page title row at the top of the canvas: the page's name, a bullet and
 * its one-line context, and the page's actions at the right end, with a
 * hairline below. It reads `usePageMeta`, so a page never renders its own
 * heading; `<PageActions>` fills the action slot.
 */
const { title, description } = useCurrentPageMeta()
</script>

<template>
  <div
    v-if="title"
    class="border-b border-border px-shell-gutter-x"
  >
    <div
      class="mx-auto flex min-h-shell-title max-w-shell flex-wrap items-center gap-x-3 gap-y-2 py-3"
    >
      <h1 class="min-w-0 truncate text-lg font-semibold text-primary">{{ title }}</h1>
      <template v-if="description">
        <span
          class="text-muted max-sm:hidden"
          aria-hidden="true"
        >
          •
        </span>
        <p class="min-w-0 truncate text-base text-muted max-sm:basis-full">{{ description }}</p>
      </template>
      <!-- Filled by `<PageActions>` from whichever page is mounted. -->
      <div
        id="app-page-actions"
        class="ml-auto flex flex-wrap items-center justify-end gap-2 empty:hidden"
      />
    </div>
  </div>
</template>
