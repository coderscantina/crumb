<script setup lang="ts">
import type { RouteLocationRaw } from 'vue-router'

import ChangeIndicator from '~/components/stats/ChangeIndicator.vue'

/**
 * Shares of something that was either done or not, one row each: the name,
 * the share as the figure with its change against the period before, a bar
 * filled to that share on a lighter track of the same colour, and the counts
 * behind it in words. A row without a share (nothing counted yet) keeps its
 * height and says so.
 */
export interface MeterItem {
  key: string
  label: string
  /** 0 to 1, or `null` when nothing was counted. */
  share: number | null
  /** The share as text: "71.4%". */
  value: string
  /** The counts behind the share, or what is missing. */
  detail: string
  change?: InstanceType<typeof ChangeIndicator>['$props']
  /** Makes the name a link to where the thing is edited. */
  to?: RouteLocationRaw
}

defineProps<{ items: MeterItem[] }>()
</script>

<template>
  <ul class="grid gap-4 text-base">
    <li
      v-for="item in items"
      :key="item.key"
      class="grid gap-1.5"
    >
      <div class="flex items-baseline gap-2">
        <span class="min-w-0 flex-1 truncate text-foreground">
          <RouterLink
            v-if="item.to"
            :to="item.to"
            class="rounded-sm text-primary underline decoration-border-strong underline-offset-2 hover:decoration-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
          >
            {{ item.label }}
          </RouterLink>
          <template v-else>{{ item.label }}</template>
        </span>
        <ChangeIndicator
          v-if="item.change"
          v-bind="item.change"
        />
        <span class="font-semibold text-primary tabular-nums">
          {{ item.share === null ? '–' : item.value }}
        </span>
      </div>
      <div
        class="h-2 overflow-hidden rounded-full bg-series-1/20"
        aria-hidden="true"
      >
        <div
          class="h-full rounded-full bg-series-1 motion-safe:transition-[width] motion-safe:duration-300"
          :style="{ width: `${(item.share ?? 0) * 100}%` }"
        />
      </div>
      <p class="truncate text-sm text-muted tabular-nums">{{ item.detail }}</p>
    </li>
  </ul>
</template>
