<script setup lang="ts">
import { api } from '~/api'
import Icon from '~/components/Icon.vue'
import StatPanel from '~/components/stats/StatPanel.vue'
import { Button } from '~/components/ui/button'
import { Skeleton } from '~/components/ui/skeleton'
import { useFormat } from '~/composables/useFormat'
import { useProjectAccess } from '~/composables/useProjectAccess'
import { projectRoute } from '~/lib/project-routes'
import { useReactiveQuery } from '~/lib/reactive'
import { toastError } from '~/lib/toast-error'
import { useI18n } from '~/plugins/i18n'

/**
 * Whether the banner is where it should be and behaves: the install check
 * per domain, and what the last scan found. A healthy line is a check and
 * its words; only what needs someone takes a colour.
 */
const props = defineProps<{ project: App.Data.ProjectData }>()

const { t } = useI18n()
const { relative, dateTime } = useFormat()
const access = useProjectAccess(() => props.project)

const scans = useReactiveQuery('scans.overview', () => ({ projectId: props.project.id }))

/** Scans run weekly, so one older than this has missed its turn. */
const STALE_DAYS = 14

const ICONS = {
  good: ['lucide:check', 'text-success'],
  bad: ['lucide:triangle-alert', 'text-destructive'],
  idle: ['lucide:circle-dashed', 'text-muted'],
  busy: ['lucide:loader-circle', 'text-muted motion-safe:animate-spin'],
} as const
type Tone = keyof typeof ICONS

const scan = computed<{ tone: Tone; text: string; at: string | null; stale?: boolean }>(() => {
  const latest = scans.data.value?.scans[0]
  if (!latest) return { tone: 'idle', text: t('scans.never'), at: null }
  if (latest.status === 'queued' || latest.status === 'running')
    return { tone: 'busy', text: t('projects.health.scanning'), at: null }
  if (latest.status === 'failed')
    return { tone: 'bad', text: t('scans.status.failed'), at: latest.finishedAt }
  if (latest.violations > 0)
    return {
      tone: 'bad',
      text: t('scans.violations.title', { count: latest.violations }),
      at: latest.finishedAt,
    }

  const age = Date.now() - new Date(latest.finishedAt ?? latest.createdAt).getTime()
  const stale = age > STALE_DAYS * 86_400_000
  return { tone: stale ? 'idle' : 'good', text: t('scans.clean'), at: latest.finishedAt, stale }
})

const INSTALL = {
  found: 'good',
  missing: 'bad',
  unreachable: 'bad',
} as const satisfies Record<string, Tone>

const domains = computed(() => {
  const checked = new Map(
    (props.project.installCheck?.domains ?? []).map((result) => [result.domain, result.status])
  )
  return props.project.domains.map((domain) => {
    const status = checked.get(domain)
    const known = status === 'found' || status === 'missing' || status === 'unreachable'
    const tone: Tone = known ? INSTALL[status] : 'idle'
    return {
      domain,
      tone,
      text: known ? t(`projects.embed.status.${status}`) : t('projects.health.unchecked'),
    }
  })
})

const checking = ref(false)
const check = async () => {
  checking.value = true
  try {
    await api.projects.checkInstall(props.project.id)
  } catch (error) {
    toastError(t, 'projects.embed.checkFailed', error)
  } finally {
    checking.value = false
  }
}
</script>

<template>
  <StatPanel :title="t('projects.health.title')">
    <div class="grid gap-5">
      <div class="grid gap-2.5">
        <div class="flex min-h-8 items-center justify-between gap-3">
          <h3 class="text-sm font-medium text-muted select-none">
            {{ t('projects.health.install') }}
          </h3>
          <Button
            v-if="project.domains.length > 0"
            variant="default"
            size="sm"
            :loading="checking"
            @click="check"
          >
            {{ t('projects.embed.check') }}
          </Button>
        </div>
        <p
          v-if="project.domains.length === 0"
          class="text-pretty text-muted"
        >
          {{ t('projects.health.noDomains') }}
          <RouterLink
            v-if="access.canEdit.value"
            :to="projectRoute(project.id, 'settings')"
            class="font-medium text-primary underline underline-offset-4"
            >{{ t('projects.health.addDomains') }}</RouterLink
          >
        </p>
        <ul
          v-else
          class="grid gap-2"
        >
          <li
            v-for="row in domains"
            :key="row.domain"
            class="flex items-start gap-2.5"
            :data-install="row.tone"
          >
            <Icon
              :name="ICONS[row.tone][0]"
              class="mt-1 shrink-0"
              :class="ICONS[row.tone][1]"
              aria-hidden="true"
            />
            <span class="grid min-w-0">
              <span class="truncate font-medium text-primary select-text">{{ row.domain }}</span>
              <span class="text-sm text-muted">{{ row.text }}</span>
            </span>
          </li>
        </ul>
        <p
          v-if="project.installCheck && project.domains.length > 0"
          class="text-sm text-muted"
        >
          {{ t('projects.embed.checked', { when: relative(project.installCheck.checkedAt) }) }}
        </p>
        <p
          v-if="domains.some((row) => row.tone === 'good')"
          class="text-sm text-pretty text-muted"
          data-install-hint
        >
          {{ t('projects.health.installHint') }}
        </p>
      </div>

      <div class="grid gap-2.5 border-t border-border pt-4">
        <div class="flex min-h-8 items-center justify-between gap-3">
          <h3 class="text-sm font-medium text-muted select-none">
            {{ t('projects.health.scan') }}
          </h3>
          <Button
            variant="default"
            size="sm"
            as-child
          >
            <RouterLink :to="projectRoute(project.id, 'scans')">
              {{ t('projects.health.openScans') }}
            </RouterLink>
          </Button>
        </div>
        <Skeleton
          v-if="scans.isPending.value"
          class="h-6 w-48"
        />
        <p
          v-else-if="scans.isError.value"
          class="text-muted"
        >
          {{ t('projects.health.scanError') }}
        </p>
        <div
          v-else
          class="flex items-start gap-2.5"
          :data-scan="scan.tone"
        >
          <Icon
            :name="ICONS[scan.tone][0]"
            class="mt-1 shrink-0"
            :class="ICONS[scan.tone][1]"
            aria-hidden="true"
          />
          <span class="grid min-w-0">
            <span class="font-medium text-primary">{{ scan.text }}</span>
            <span
              v-if="scan.at"
              class="text-sm text-muted"
              :title="dateTime(scan.at)"
            >
              {{
                scan.stale
                  ? t('projects.health.stale', { when: relative(scan.at) })
                  : relative(scan.at)
              }}
            </span>
          </span>
        </div>
      </div>
    </div>
  </StatPanel>
</template>
