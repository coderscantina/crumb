<script setup lang="ts">
import { useBrand } from '~/composables/useBrand'
import { appConfig } from '~/lib/app-config'

/**
 * The brand's mark at the size the caller gives. An uploaded logo sits on a
 * white tile, so a dark mark stays legible in dark mode; a brand with a name
 * and no logo shows its initial; crumb's own brand shows the crumb mark.
 */
const brand = useBrand()
const initial = computed(() => brand.value.name.trim().charAt(0).toUpperCase())
</script>

<template>
  <span
    v-if="brand.logoUrl"
    class="grid shrink-0 place-items-center overflow-hidden rounded-lg bg-white p-0.5"
    aria-hidden="true"
  >
    <img
      :src="brand.logoUrl"
      alt=""
      class="size-full object-contain"
    />
  </span>
  <span
    v-else-if="brand.whiteLabel || !appConfig.brand.logo"
    class="grid shrink-0 place-items-center rounded-lg bg-primary text-sm font-semibold text-primary-foreground"
    aria-hidden="true"
  >
    {{ initial }}
  </span>
  <component
    :is="appConfig.brand.logo"
    v-else
    class="shrink-0"
    aria-hidden="true"
  />
</template>
