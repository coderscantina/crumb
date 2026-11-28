<script setup lang="ts">
/**
 * The frame every account page shares: one line of intent, and the sections
 * below it separated by rules. The title is the page title row's, from
 * `usePageMeta`. Pages put `SettingsSection`s in the slot and nothing else.
 */
defineProps<{
  description?: string
}>()
</script>

<template>
  <article class="grid gap-8">
    <p
      v-if="description"
      class="max-w-prose text-base text-pretty text-muted"
    >
      {{ description }}
    </p>

    <div class="divide-y divide-border">
      <slot />
    </div>
  </article>
</template>
