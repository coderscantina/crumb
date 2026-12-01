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
import { provideStatSheet } from '~/composables/useStatSheet'
import { projectRoute } from '~/lib/project-routes'
import { useI18n } from '~/plugins/i18n'

/**
 * A project's consent statistics: the dashboard's figures for this one
 * banner, the results of its latest banner experiment, a year of choices as
 * a calendar, and the records as a file. Laid out as one sheet, like the
 * dashboard: no cards, every block a hairline and a quiet heading.
 * Mounted as the project's consent section (lib/project-sections.ts).
 */
const props = defineProps<{ project: App.Data.ProjectData }>()
const projectId = computed(() => props.project.id)

const { t } = useI18n()
provideStatSheet()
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
  <div class="grid gap-8">
    <PageActions>
      <StatsFreshness :stats="stats" />
      <StatsPeriodPicker />
    </PageActions>

    <ConsentTiles
      :stats="stats"
      :details="details"
    />
    <!-- Under the strip's hairline, so the first row draws none of its own. -->
    <div class="grid gap-8 lg:grid-cols-3 lg:gap-x-10">
      <ConsentChartPanel
        :stats="stats"
        class="border-t-0 lg:col-span-2"
      />
      <ConsentBreakdownPanel
        :stats="stats"
        class="lg:border-t-0"
      />
    </div>
    <ExperimentResults :project-id="projectId" />
    <ConsentCalendarPanel :scope="scope" />
    <div class="grid gap-8 lg:grid-cols-3 lg:gap-x-10">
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
