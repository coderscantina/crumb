<script setup lang="ts">
import CookieEmbedSnippet from '~/components/projects/CookieEmbedSnippet.vue'
import EmbedSnippet from '~/components/projects/EmbedSnippet.vue'
import PublicationHistory from '~/components/projects/PublicationHistory.vue'
import PublishPanel from '~/components/projects/PublishPanel.vue'

/** A project's first page: publishing it, its history and how to install it. */
defineProps<{ project: App.Data.ProjectData }>()
</script>

<template>
  <div class="grid gap-8 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
    <div class="grid content-start gap-6">
      <PublishPanel :project="project" />
      <PublicationHistory :project-id="project.id" />
    </div>
    <EmbedSnippet :project="project" />
    <CookieEmbedSnippet />
  </div>
</template>
