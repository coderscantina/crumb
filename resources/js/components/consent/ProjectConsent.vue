<script setup lang="ts">
import ConsentExport from '~/components/consent/ConsentExport.vue'
import ConsentStats from '~/components/consent/ConsentStats.vue'
import ExperimentResults from '~/components/consent/ExperimentResults.vue'
import { useI18n } from '~/plugins/i18n'

/** A project's consent tab: what its visitors chose, its banner experiment's results, and its records as a file. */
const props = defineProps<{ project: App.Data.ProjectData }>()

const { t } = useI18n()
</script>

<template>
  <div class="grid grid-cols-[minmax(0,1fr)] gap-8 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
    <div class="grid content-start gap-8">
      <ConsentStats :project-id="props.project.id" />
      <ExperimentResults :project-id="props.project.id" />
    </div>
    <section class="grid content-start gap-3">
      <div class="grid gap-1">
        <h3 class="text-sm font-medium text-primary select-none">
          {{ t('consent.export.projectTitle') }}
        </h3>
        <p class="text-sm text-muted">{{ t('consent.export.projectDescription') }}</p>
      </div>
      <ConsentExport
        :scope="{ projectId: props.project.id }"
        id-prefix="project-consent-export"
      />
    </section>
  </div>
</template>
