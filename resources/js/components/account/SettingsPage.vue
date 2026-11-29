<script setup lang="ts">
/**
 * The frame every settings page shares: its sections, separated by rules.
 * The title and the one line of intent are the page title row's, from
 * `usePageMeta`. Pages put `SettingsSection`s in the slot and nothing else.
 */
</script>

<template>
  <article class="divide-y divide-border">
    <slot />
  </article>
</template>
