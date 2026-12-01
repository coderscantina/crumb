<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import StatPanel from '~/components/stats/StatPanel.vue'
import { Button } from '~/components/ui/button'
import { Skeleton } from '~/components/ui/skeleton'
import { useAuth } from '~/composables/useAuth'
import { useFormat } from '~/composables/useFormat'
import { hasAbilityRequirement } from '~/lib/access-control'
import { ATTENTION_REASONS, clientAttention } from '~/lib/attention'
import { projectRoute } from '~/lib/project-routes'
import { useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * The projects that need someone, most urgent first, as plain rows: the
 * project on the left, each reason as a sentence with its action as a text
 * button on the right. Only "Review and publish" is in the accent, because
 * it is the one that reaches visitors. A project with nothing to do is not
 * listed, and the panel says nothing more than that when the list is empty.
 *
 * A client's person sees what waits for them and the problems on their own
 * sites, in their words; the agency's housekeeping stays out.
 */
const props = defineProps<{ clientId?: string }>()

const { t } = useI18n()
const { relative } = useFormat()
const auth = useAuth()

const attention = useReactiveQuery(
  'projects.attention',
  () => ({ clientId: props.clientId ?? null }),
  { list: true }
)

const REASONS = ATTENTION_REASONS

const forClient = computed(() => auth.me.value?.client != null)
/** A client's person who approves reads the wait as theirs. */
const approves = computed(() => auth.me.value?.client?.rights === 'approve')
const checksTexts = computed(() => hasAbilityRequirement(auth.me.value, 'locales.manage'))

function sentence(issue: App.Data.AttentionIssueData) {
  const count = issue.count ?? 0
  const time = issue.at ? relative(issue.at) : ''
  if (issue.type === 'approval' && approves.value) {
    return t('dashboard.attention.types.approvalOwn', { time })
  }
  if (forClient.value) return t(`dashboard.attention.client.${issue.type}`, { count, time })
  return t(`dashboard.attention.types.${issue.type}`, { count, time })
}

/** What the reason's button says: approving your own request reads as reviewing it. */
const action = (issue: App.Data.AttentionIssueData) =>
  issue.type === 'approval' && approves.value
    ? t('dashboard.attention.actions.approvalOwn')
    : t(`dashboard.attention.actions.${issue.type}`)

/** Unchecked texts are checked on the translations page, by whoever may; everything else in the project. */
const target = (project: App.Data.ProjectAttentionData, issue: App.Data.AttentionIssueData) =>
  issue.type === 'texts' && checksTexts.value
    ? { name: 'translations' }
    : projectRoute(project.projectId, REASONS[issue.type].section)

const projects = computed(() => {
  const all = attention.data.value ?? []
  return forClient.value ? clientAttention(all) : all
})
</script>

<template>
  <StatPanel
    :title="t('dashboard.attention.title')"
    :meta="
      projects.length > 0 ? t('dashboard.attention.count', { count: projects.length }) : undefined
    "
  >
    <div
      v-if="!attention.data.value"
      class="grid gap-2"
    >
      <Skeleton
        v-for="row in 3"
        :key="row"
        class="h-9 w-full"
      />
    </div>
    <p
      v-else-if="projects.length === 0"
      class="flex items-center gap-2 text-list text-muted"
    >
      <Icon
        name="lucide:check"
        size="16"
        aria-hidden="true"
      />
      {{ forClient ? t('dashboard.attention.client.none') : t('dashboard.attention.none') }}
    </p>
    <ul
      v-else
      class="border-b border-border"
    >
      <li
        v-for="project in projects"
        :key="project.projectId"
        class="grid gap-x-6 border-t border-border py-1.5 md:grid-cols-[minmax(0,16rem)_minmax(0,1fr)]"
        :data-attention="project.projectName"
      >
        <p class="flex min-h-9 min-w-0 items-center gap-2 text-list">
          <RouterLink
            :to="projectRoute(project.projectId)"
            class="min-w-0 truncate rounded-sm font-medium text-primary hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
          >
            {{ project.projectName }}
          </RouterLink>
          <span
            v-if="!forClient"
            class="min-w-0 shrink-[100] truncate text-sm text-muted"
            >{{ project.clientName }}</span
          >
        </p>
        <ul class="grid min-w-0">
          <li
            v-for="issue in project.issues"
            :key="issue.type"
            class="flex min-h-9 items-center gap-3 text-list"
            :data-issue="issue.type"
          >
            <Icon
              :name="REASONS[issue.type].icon"
              size="16"
              class="shrink-0"
              :class="REASONS[issue.type].tone"
              aria-hidden="true"
            />
            <span class="min-w-0 flex-1 text-pretty text-foreground">{{ sentence(issue) }}</span>
            <Button
              :variant="issue.type === 'unpublished' ? 'accent' : 'ghost'"
              size="sm"
              class="shrink-0"
              as-child
            >
              <RouterLink :to="target(project, issue)">
                {{ action(issue) }}
                <span class="sr-only">: {{ project.projectName }}</span>
              </RouterLink>
            </Button>
          </li>
        </ul>
      </li>
    </ul>
  </StatPanel>
</template>
