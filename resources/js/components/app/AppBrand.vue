<script setup lang="ts">
import AppBrandMark from '~/components/app/AppBrandMark.vue'
import { useBrand } from '~/composables/useBrand'
import { appConfig } from '~/lib/app-config'

defineProps<{
  /** Rail mode: the mark alone, with the name kept for screen readers. */
  compact?: boolean
}>()

const brand = useBrand()
</script>

<template>
  <RouterLink
    :to="{ name: appConfig.brand.homeRouteName }"
    class="flex h-9 min-w-0 items-center gap-2.5 rounded-control px-1 text-base font-semibold text-sidebar-accent-foreground transition-opacity duration-200 ease-butter hover:opacity-80"
    :class="compact && 'w-9 justify-center px-0'"
  >
    <AppBrandMark class="size-7" />
    <span
      class="truncate"
      :class="compact && 'sr-only'"
    >
      {{ brand.name }}
    </span>
  </RouterLink>
</template>
