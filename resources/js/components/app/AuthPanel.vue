<script setup lang="ts">
import AppBrandMark from '~/components/app/AppBrandMark.vue'
import { useBrand } from '~/composables/useBrand'

defineProps<{
  title: string
  description?: string
  /** Hides the mark on pages that already sit under one. */
  hideBrand?: boolean
}>()

const brand = useBrand()
</script>

<template>
  <section class="grid gap-6">
    <header class="grid gap-2">
      <!-- From `lg` up the brand half carries the mark; below it, the form does. -->
      <p
        v-if="!hideBrand"
        class="mb-4 flex items-center gap-2 text-base font-semibold text-primary select-none lg:hidden"
      >
        <AppBrandMark class="size-7" />
        {{ brand.name }}
      </p>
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
