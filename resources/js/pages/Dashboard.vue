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
import ClientWelcome from '~/components/onboarding/ClientWelcome.vue'
import TeamStart from '~/components/onboarding/TeamStart.vue'
import { useAuth } from '~/composables/useAuth'
import { useConsentStats, useStatsFormat } from '~/composables/useConsentStats'
import { useOnboarding } from '~/composables/useOnboarding'
import { usePageMeta } from '~/composables/usePageMeta'
import { provideStatSheet } from '~/composables/useStatSheet'
import { hasAbilityRequirement } from '~/lib/access-control'
import { OUTLIER_MIN_CHOICES, pickOutlier } from '~/lib/consent-outlier'
import { optInRate, rejectRate } from '~/lib/consent-stats'
import { projectRoute } from '~/lib/project-routes'
import { useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * What the banners did and what needs someone: the team's projects for the
 * agency, their own client's for a client's person. The period at the top
 * right applies to every figure, and every figure links to where it is acted
 * on: a project's statistics, its scans, its publish panel, the records.
 *
 * One sheet with no cards: what needs attention leads, then the four figures
 * as one strip, the choices over time, the categories, regions and activity
 * side by side, and the projects. Every section is a hairline and a quiet
 * heading on the paper.
 *
 * A team without a recorded choice gets the guided start instead of a page
 * of zeros, and a client's person their welcome and the publishes that wait
 * for them.
 */
const { t } = useI18n()
const auth = useAuth()
const format = useStatsFormat()

usePageMeta(() => ({ title: t('nav.dashboard') }))
provideStatSheet()

/** A client's person sees their client; the agency sees every client. */
const clientId = computed(() => auth.me.value?.client?.id)
const seesConsent = computed(() => hasAbilityRequirement(auth.me.value, 'consent.view'))

const onboarding = useOnboarding()
/** Figures say something once a choice is in, or once the guide was put away. */
const showStats = computed(() => seesConsent.value && !onboarding.guiding.value)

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

/**
 * The rate tiles name the project that stands out and link to its
 * statistics. Projects with too few choices in the period are left out, or
 * the tiles say there are too few to compare.
 */
const details = computed(() => {
  const records = { text: t('stats.tiles.records'), to: { name: 'consent' } }
  const outlier = pickOutlier(projects.data.value ?? [])
  if (outlier === null) return { choices: records }
  if (outlier === 'too-few') {
    const tooFew = { text: t('stats.tiles.tooFew', { count: OUTLIER_MIN_CHOICES }) }
    return { choices: records, optIn: tooFew, reject: tooFew }
  }

  const to = projectRoute(outlier.projectId, 'consent')
  return {
    choices: records,
    optIn: {
      text: t('stats.tiles.lowest', {
        project: outlier.projectName,
        rate: format.wholePercent(optInRate(outlier) ?? 0),
      }),
      to,
    },
    reject: {
      text: t('stats.tiles.highest', {
        project: outlier.projectName,
        rate: format.wholePercent(rejectRate(outlier) ?? 0),
      }),
      to,
    },
  }
})
</script>

<template>
  <div
    v-if="!onboarding.pending.value"
    class="grid gap-8"
  >
    <PageActions v-if="showStats">
      <StatsFreshness :stats="stats" />
      <StatsPeriodPicker />
    </PageActions>

    <TeamStart
      v-if="onboarding.guiding.value && onboarding.status.value"
      :status="onboarding.status.value"
      @dismiss="onboarding.dismiss()"
    />
    <ClientWelcome
      v-else-if="auth.me.value?.client"
      :client="auth.me.value.client"
      :team="auth.me.value.team?.name ?? ''"
      :name="auth.me.value.user.name"
      :greeting="!onboarding.welcomed.value"
      @dismiss="onboarding.welcome()"
    />

    <!-- The first section sits under the title row's hairline, and the chart
         under the strip's, so neither draws its own. -->
    <template v-if="showStats">
      <AttentionPanel
        :client-id="clientId"
        class="border-t-0"
      />
      <ConsentTiles
        :stats="stats"
        :details="details"
      />
      <ConsentChartPanel
        :stats="stats"
        class="border-t-0"
      />
      <div class="grid gap-8 md:grid-cols-2 md:gap-x-10 lg:grid-cols-3">
        <ConsentCategoriesPanel :stats="stats" />
        <ConsentBreakdownPanel :stats="stats" />
        <ActivityPanel
          :client-id="clientId"
          class="md:max-lg:col-span-2"
        />
      </div>
      <ProjectConsentTable :client-id="clientId" />
    </template>

    <!-- Before the first project there is nothing to attend to and nothing that happened. -->
    <div
      v-else-if="!onboarding.guiding.value || (onboarding.status.value?.projects ?? 0) > 0"
      class="grid gap-8 lg:grid-cols-2 lg:gap-x-10"
    >
      <AttentionPanel :client-id="clientId" />
      <ActivityPanel :client-id="clientId" />
    </div>
  </div>
</template>
