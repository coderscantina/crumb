<script setup lang="ts">
import ErrorBoundary from '~/components/ErrorBoundary.vue'

/** A page that stands alone, outside the shell: a shared report a client opens from a link. */
</script>

<template>
  <main class="min-h-svh overflow-x-clip bg-surface">
    <ErrorBoundary>
      <slot />
    </ErrorBoundary>
  </main>
</template>
