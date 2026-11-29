<script setup lang="ts">
import { useCurrentPageMeta } from '~/composables/usePageMeta'

/**
 * The page title row at the top of the canvas: the page's name, a bullet and
 * its one-line context, and the page's actions at the right end, with a
 * hairline below. It reads `usePageMeta`, so a page never renders its own
 * heading; `<PageActions>` fills the action slot. Actions wrap where they run
 * out of room; a page adds no layout of its own for narrow widths.
 */
const { title, description } = useCurrentPageMeta()
</script>

<template>
  <div
    v-if="title"
    class="border-b border-border px-shell-gutter-x"
  >
    <!-- One line from `sm` up: the description gives way first and truncates,
         so a long one never pushes the actions onto a second row. Actions that
         do not fit beside the title take rows of their own. -->
    <div
      class="mx-auto flex min-h-shell-title max-w-shell flex-wrap items-center gap-x-3 gap-y-2 py-3"
    >
      <h1 class="min-w-0 shrink-0 truncate text-lg font-semibold text-primary max-sm:shrink">
        {{ title }}
      </h1>
      <template v-if="description">
        <span
          class="text-muted max-sm:hidden"
          aria-hidden="true"
        >
          •
        </span>
        <p
          class="min-w-0 flex-1 truncate text-base text-muted max-sm:line-clamp-2 max-sm:basis-full max-sm:whitespace-normal"
          :title="description"
        >
          {{ description }}
        </p>
      </template>
      <!-- Filled by `<PageActions>` from whichever page is mounted. -->
      <div
        id="app-page-actions"
        class="ml-auto flex max-w-full flex-wrap items-center justify-end gap-2 empty:hidden *:min-w-0"
      />
    </div>
  </div>
</template>
