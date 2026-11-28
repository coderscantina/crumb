<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import StatPanel from '~/components/stats/StatPanel.vue'
import { Skeleton } from '~/components/ui/skeleton'
import { useAuth } from '~/composables/useAuth'
import { useFormat } from '~/composables/useFormat'
import { hasAbilityRequirement } from '~/lib/access-control'
import type { ProjectSection } from '~/lib/project-routes'
import { projectRoute } from '~/lib/project-routes'
import { useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * The projects that need someone, most urgent first. Every reason is a
 * sentence and a link to the place it is dealt with: the scans, the publish
 * panel, the texts. A project with nothing to do is not listed, and the
 * panel says nothing more than that when the list is empty.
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

type Type = App.Enums.AttentionType

/** Where a reason is dealt with, and how loud it is: red breaks the banner, amber waits on someone. */
const REASONS: Record<Type, { section: ProjectSection; icon: string; tone: string }> = {
  violations: { section: 'scans', icon: 'lucide:shield-alert', tone: 'text-destructive' },
  install: { section: 'overview', icon: 'lucide:unplug', tone: 'text-destructive' },
  'scan-failed': { section: 'scans', icon: 'lucide:circle-x', tone: 'text-destructive' },
  approval: { section: 'overview', icon: 'lucide:hourglass', tone: 'text-warning' },
  unpublished: { section: 'overview', icon: 'lucide:upload', tone: 'text-warning' },
  draft: { section: 'overview', icon: 'lucide:file-pen-line', tone: 'text-warning' },
  'scan-missing': { section: 'scans', icon: 'lucide:scan-search', tone: 'text-muted' },
  'scan-stale': { section: 'scans', icon: 'lucide:history', tone: 'text-muted' },
  texts: { section: 'texts', icon: 'lucide:languages', tone: 'text-muted' },
}

/** A client's person who approves reads the wait as theirs. */
const approves = computed(() => auth.me.value?.client?.rights === 'approve')
const checksTexts = computed(() => hasAbilityRequirement(auth.me.value, 'locales.manage'))

function sentence(issue: App.Data.AttentionIssueData) {
  const count = issue.count ?? 0
  const time = issue.at ? relative(issue.at) : ''
  if (issue.type === 'approval' && approves.value) {
    return t('dashboard.attention.types.approvalOwn', { time })
  }
  return t(`dashboard.attention.types.${issue.type}`, { count, time })
}

/** Unchecked texts are checked on the translations page, by whoever may; everything else in the project. */
const target = (project: App.Data.ProjectAttentionData, issue: App.Data.AttentionIssueData) =>
  issue.type === 'texts' && checksTexts.value
    ? { name: 'translations' }
    : projectRoute(project.projectId, REASONS[issue.type].section)

const projects = computed(() => attention.data.value ?? [])
</script>

<template>
  <StatPanel
    :title="t('dashboard.attention.title')"
    :meta="
      projects.length > 0 ? t('dashboard.attention.count', { count: projects.length }) : undefined
    "
  >
    <!-- Beside the chart the list takes the chart's height and scrolls inside it. -->
    <div class="relative lg:h-full lg:min-h-56">
      <div class="scroll-fade-y max-lg:max-h-96 lg:absolute lg:inset-0">
        <div
          v-if="!attention.data.value"
          class="grid gap-3"
        >
          <Skeleton
            v-for="row in 3"
            :key="row"
            class="h-14 w-full"
          />
        </div>
        <p
          v-else-if="projects.length === 0"
          class="flex items-center gap-2 text-base text-muted"
        >
          <Icon
            name="lucide:check"
            size="16"
            aria-hidden="true"
          />
          {{ t('dashboard.attention.none') }}
        </p>
        <ul
          v-else
          class="grid gap-4"
        >
          <li
            v-for="project in projects"
            :key="project.projectId"
            class="grid gap-1"
          >
            <p class="flex items-baseline gap-2 text-base">
              <RouterLink
                :to="projectRoute(project.projectId)"
                class="min-w-0 truncate rounded-sm font-semibold text-primary hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
              >
                {{ project.projectName }}
              </RouterLink>
              <span class="shrink-0 truncate text-sm text-muted">{{ project.clientName }}</span>
            </p>
            <ul class="grid gap-0.5">
              <li
                v-for="issue in project.issues"
                :key="issue.type"
              >
                <RouterLink
                  :to="target(project, issue)"
                  class="group flex items-start gap-2 rounded-sm text-base text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                >
                  <Icon
                    :name="REASONS[issue.type].icon"
                    size="16"
                    class="mt-1 shrink-0"
                    :class="REASONS[issue.type].tone"
                    aria-hidden="true"
                  />
                  <span class="min-w-0 group-hover:text-primary group-hover:underline">
                    {{ sentence(issue) }}
                  </span>
                </RouterLink>
              </li>
            </ul>
          </li>
        </ul>
      </div>
    </div>
  </StatPanel>
</template>
