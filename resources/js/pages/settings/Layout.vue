<script setup lang="ts">
/**
 * The settings area: the person, the team and the installation. Its
 * navigation is the sidebar's while a page below this is open, so the canvas
 * holds the page alone. A form page reads at column width, a table takes the
 * canvas.
 */
const route = useRoute()
</script>

<template>
  <RouterView v-slot="{ Component }">
    <div
      :key="route.path"
      class="page-enter"
      :class="route.meta.narrow && 'max-w-3xl'"
    >
      <component :is="Component" />
    </div>
  </RouterView>
</template>
