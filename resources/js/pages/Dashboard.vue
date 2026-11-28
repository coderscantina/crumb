<script setup lang="ts">
import PageActions from '~/components/app/PageActions.vue'
import ConsentBreakdownPanel from '~/components/consent/ConsentBreakdownPanel.vue'
import ConsentCategoriesPanel from '~/components/consent/ConsentCategoriesPanel.vue'
import ConsentChartPanel from '~/components/consent/ConsentChartPanel.vue'
import ConsentTiles from '~/components/consent/ConsentTiles.vue'
import StatsFreshness from '~/components/consent/StatsFreshness.vue'
import StatsPeriodPicker from '~/components/consent/StatsPeriodPicker.vue'
import ActivityPanel from '~/components/dashboard/ActivityPanel.vue'
import AttentionPanel from '~/components/dashboard/AttentionPanel.vue'
import ProjectConsentTable from '~/components/dashboard/ProjectConsentTable.vue'
import { useAuth } from '~/composables/useAuth'
import { useConsentStats, useStatsFormat } from '~/composables/useConsentStats'
import { usePageMeta } from '~/composables/usePageMeta'
import { hasAbilityRequirement } from '~/lib/access-control'
import { optInRate, rejectRate } from '~/lib/consent-stats'
import { projectRoute } from '~/lib/project-routes'
import { useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * What the banners did and what needs someone: the team's projects for the
 * agency, their own client's for a client's person. The period at the top
 * right applies to every figure, and every figure links to where it is acted
 * on: a project's statistics, its scans, its publish panel, the records.
 */
const { t } = useI18n()
const auth = useAuth()
const format = useStatsFormat()

usePageMeta(() => ({ title: t('nav.dashboard') }))

/** A client's person sees their client; the agency sees every client. */
const clientId = computed(() => auth.me.value?.client?.id)
const seesConsent = computed(() => hasAbilityRequirement(auth.me.value, 'consent.view'))

const { days, stats } = useConsentStats(() => ({
  projectId: null,
  clientId: clientId.value ?? null,
}))

// The same question the projects table asks, so both share one subscription.
const projects = useReactiveQuery(
  'projects.consent',
  () => ({ clientId: clientId.value ?? null, days: days.value, all: false }),
  { list: true }
)

/** The rate tiles name the project that stands out and link to its statistics. */
const details = computed(() => {
  const rated = (projects.data.value ?? []).filter((project) => project.records > 0)
  const lowest = rated.toSorted((a, b) => (optInRate(a) ?? 0) - (optInRate(b) ?? 0))[0]
  const records = { text: t('stats.tiles.records'), to: { name: 'consent' } }
  if (!lowest || rated.length < 2) return { choices: records }

  const to = projectRoute(lowest.projectId, 'consent')
  return {
    choices: records,
    optIn: {
      text: t('stats.tiles.lowest', {
        project: lowest.projectName,
        rate: format.wholePercent(optInRate(lowest) ?? 0),
      }),
      to,
    },
    reject: {
      text: t('stats.tiles.highest', {
        project: lowest.projectName,
        rate: format.wholePercent(rejectRate(lowest) ?? 0),
      }),
      to,
    },
  }
})
</script>

<template>
  <div class="grid gap-3">
    <PageActions v-if="seesConsent">
      <StatsFreshness :stats="stats" />
      <StatsPeriodPicker />
    </PageActions>

    <template v-if="seesConsent">
      <ConsentTiles
        :stats="stats"
        :details="details"
      />
      <div class="grid gap-3 lg:grid-cols-3">
        <ConsentChartPanel
          :stats="stats"
          class="lg:col-span-2"
        />
        <AttentionPanel :client-id="clientId" />
      </div>
      <div class="grid gap-3 md:grid-cols-2 lg:grid-cols-3">
        <ConsentCategoriesPanel :stats="stats" />
        <ConsentBreakdownPanel :stats="stats" />
        <ActivityPanel
          :client-id="clientId"
          class="md:max-lg:col-span-2"
        />
      </div>
      <ProjectConsentTable
        :client-id="clientId"
        class="mt-3"
      />
    </template>

    <div
      v-else
      class="grid gap-3 lg:grid-cols-2"
    >
      <AttentionPanel :client-id="clientId" />
      <ActivityPanel :client-id="clientId" />
    </div>
  </div>
</template>
