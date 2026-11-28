<script setup lang="ts">
import InstallGuide from '~/components/projects/InstallGuide.vue'
import NextSteps from '~/components/projects/NextSteps.vue'
import ProjectHealth from '~/components/projects/ProjectHealth.vue'
import ProjectStatus from '~/components/projects/ProjectStatus.vue'
import PublicationHistory from '~/components/projects/PublicationHistory.vue'

/**
 * A project's home: where its banner stands and what waits, what is left to
 * do on a new project, whether the sites carry it and scan clean, how to
 * install it, and what was published before.
 */
defineProps<{ project: App.Data.ProjectData }>()
</script>

<template>
  <div class="grid gap-3 lg:grid-cols-3">
    <ProjectStatus
      :project="project"
      class="lg:col-span-3"
    />
    <div class="grid min-w-0 content-start gap-3 lg:col-span-2">
      <NextSteps :project="project" />
      <InstallGuide
        id="install"
        :project="project"
        class="scroll-mt-4"
      />
    </div>
    <div class="grid min-w-0 content-start gap-3">
      <ProjectHealth :project="project" />
      <PublicationHistory :project-id="project.id" />
    </div>
  </div>
</template>
