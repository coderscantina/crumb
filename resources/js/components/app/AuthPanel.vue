<script setup lang="ts">
import AppBrandMark from '~/components/app/AppBrandMark.vue'

defineProps<{
  title: string
  description?: string
  /** Hides the mark on pages that already sit under one. */
  hideBrand?: boolean
}>()
</script>

<template>
  <section class="grid gap-6">
    <header class="grid gap-2">
      <AppBrandMark
        v-if="!hideBrand"
        class="size-7 lg:hidden"
      />
      <h1 class="text-2xl font-semibold text-balance text-primary">{{ title }}</h1>
      <p
        v-if="description"
        class="text-sm text-muted"
      >
        {{ description }}
      </p>
    </header>

    <slot />

    <footer
      v-if="$slots.footer"
      class="text-sm text-muted"
    >
      <slot name="footer" />
    </footer>
  </section>
</template>
