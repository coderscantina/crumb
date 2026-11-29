<script setup lang="ts">
import PageActions from '~/components/app/PageActions.vue'
import ConsentBreakdownPanel from '~/components/consent/ConsentBreakdownPanel.vue'
import ConsentCalendarPanel from '~/components/consent/ConsentCalendarPanel.vue'
import ConsentCategoriesPanel from '~/components/consent/ConsentCategoriesPanel.vue'
import ConsentChartPanel from '~/components/consent/ConsentChartPanel.vue'
import ConsentExport from '~/components/consent/ConsentExport.vue'
import ConsentTiles from '~/components/consent/ConsentTiles.vue'
import ExperimentResults from '~/components/consent/ExperimentResults.vue'
import StatsFreshness from '~/components/consent/StatsFreshness.vue'
import StatsPeriodPicker from '~/components/consent/StatsPeriodPicker.vue'
import StatPanel from '~/components/stats/StatPanel.vue'
import { useConsentStats } from '~/composables/useConsentStats'
import { projectRoute } from '~/lib/project-routes'
import { useI18n } from '~/plugins/i18n'

/**
 * A project's consent statistics: the dashboard's figures for this one
 * banner, the results of its latest banner experiment, a year of choices as
 * a calendar, and the records as a file.
 * Mounted as the project's consent section (lib/project-sections.ts).
 */
const props = defineProps<{ project: App.Data.ProjectData }>()
const projectId = computed(() => props.project.id)

const { t } = useI18n()
const scope = computed(() => ({ projectId: projectId.value, clientId: null }))
const { stats } = useConsentStats(scope)

/** Each figure links to the lever behind it: the look of the banner, the policy, the export below. */
const details = computed(() => ({
  choices: { text: t('stats.tiles.export'), to: { hash: '#consent-export' } },
  optIn: { text: t('stats.tiles.design'), to: projectRoute(projectId.value, 'theme') },
  reject: { text: t('stats.tiles.design'), to: projectRoute(projectId.value, 'theme') },
  gpc: { text: t('stats.tiles.policy'), to: projectRoute(projectId.value, 'policy') },
}))
</script>

<template>
  <div class="grid gap-3">
    <PageActions>
      <StatsFreshness :stats="stats" />
      <StatsPeriodPicker />
    </PageActions>

    <ConsentTiles
      :stats="stats"
      :details="details"
    />
    <div class="grid gap-3 lg:grid-cols-3">
      <ConsentChartPanel
        :stats="stats"
        class="lg:col-span-2"
      />
      <ConsentBreakdownPanel :stats="stats" />
    </div>
    <ExperimentResults :project-id="projectId" />
    <ConsentCalendarPanel :scope="scope" />
    <div class="grid gap-3 lg:grid-cols-3">
      <ConsentCategoriesPanel
        :stats="stats"
        :to="projectRoute(projectId, 'services')"
      />
      <StatPanel
        id="consent-export"
        :title="t('stats.export.title')"
        class="scroll-mt-4 lg:col-span-2"
      >
        <div class="grid gap-3">
          <p class="text-sm text-muted">{{ t('consent.export.projectDescription') }}</p>
          <ConsentExport
            :scope="{ projectId }"
            id-prefix="project-consent-export"
          />
        </div>
      </StatPanel>
    </div>
  </div>
</template>
