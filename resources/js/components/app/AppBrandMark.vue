<script setup lang="ts">
import { useBrand } from '~/composables/useBrand'
import { appConfig } from '~/lib/app-config'

/**
 * The brand's mark at the size the caller gives. An uploaded logo sits on a
 * white tile, so a dark mark stays legible in dark mode; without one, the
 * crumb mark shows, also under a white-label name.
 */
const brand = useBrand()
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
  <component
    :is="appConfig.brand.logo"
    v-else
    class="shrink-0"
    aria-hidden="true"
  />
</template>
