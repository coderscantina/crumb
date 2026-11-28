<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import { appConfig } from '~/lib/app-config'

defineProps<{
  /** Rail mode: the mark alone, with the name kept for screen readers. */
  compact?: boolean
}>()

const brand = appConfig.brand
</script>

<template>
  <RouterLink
    :to="{ name: brand.homeRouteName }"
    class="flex h-9 min-w-0 items-center gap-2.5 rounded-control px-1 text-base font-semibold text-sidebar-accent-foreground transition-opacity duration-200 ease-butter hover:opacity-80"
    :class="compact && 'w-9 justify-center px-0'"
  >
    <component
      :is="brand.logo"
      v-if="brand.logo"
      class="size-7 shrink-0"
      aria-hidden="true"
    />
    <span
      v-else
      class="grid size-7 shrink-0 place-items-center rounded-lg bg-accent text-accent-foreground"
      aria-hidden="true"
    >
      <Icon
        :name="brand.icon"
        size="16"
      />
    </span>
    <span
      class="truncate"
      :class="compact && 'sr-only'"
    >
      {{ brand.name }}
    </span>
  </RouterLink>
</template>
