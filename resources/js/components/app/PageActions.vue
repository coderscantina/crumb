<script setup lang="ts">
/**
 * Puts a page's actions at the right end of the page title row
 * without the page having to know the shell exists. Teleport rather than a
 * layout slot: a page is rendered by `<RouterView>`, so it has no slot to
 * fill.
 *
 *   <PageActions><Button>New post</Button></PageActions>
 */
const TARGET = '#app-page-actions'
</script>

<template>
  <!-- `defer`: the header is patched in the same pass as the page, so the
       target does not exist yet when this teleport is first evaluated.
       Deferring resolves it after the render cycle instead. -->
  <Teleport
    defer
    :to="TARGET"
  >
    <slot />
  </Teleport>
</template>
