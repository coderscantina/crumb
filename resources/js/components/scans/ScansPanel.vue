<script setup lang="ts">
import PageActions from '~/components/app/PageActions.vue'
import Icon from '~/components/Icon.vue'
import SectionError from '~/components/projects/SectionError.vue'
import BasicAuthDialog from '~/components/scans/BasicAuthDialog.vue'
import ScanFindings from '~/components/scans/ScanFindings.vue'
import ScanReportShare from '~/components/scans/ScanReportShare.vue'
import ScanSettingsDialog from '~/components/scans/ScanSettingsDialog.vue'
import StatPanel from '~/components/stats/StatPanel.vue'
import { Badge } from '~/components/ui/badge'
import { Button } from '~/components/ui/button'
import { EmptyState } from '~/components/ui/empty-state'
import { SelectField } from '~/components/ui/form'
import { Skeleton } from '~/components/ui/skeleton'
import { Switch } from '~/components/ui/switch'
import { useAuth } from '~/composables/useAuth'
import { useFormat } from '~/composables/useFormat'
import { useProjectAccess } from '~/composables/useProjectAccess'
import { useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * A project's scans: the latest one, with "Scan now" in the title row, how
 * the project is scanned, the history, and the findings of the scan picked
 * there. The picked scan is in the URL, so a link opens the same one.
 */
const props = defineProps<{ project: App.Data.ProjectData }>()

const { t } = useI18n()
const { dateTime } = useFormat()
const route = useRoute()
const router = useRouter()
const access = useProjectAccess(() => props.project)
const auth = useAuth()

const overview = useReactiveQuery('scans.overview', () => ({ projectId: props.project.id }))
const request = useReactiveMutation('scans.request')
// The switch moves at once; the server's answer confirms or puts it back.
const settings = useReactiveMutation('scans.updateSettings', {
  optimistic: (cache, args) =>
    cache.patch(['scans.overview', { projectId: args.projectId }], (current) => ({
      ...current,
      weekly: args.weekly,
    })),
})
const settingsOpen = ref(false)
const basicAuthOpen = ref(false)

const scans = computed(() => overview.data.value?.scans ?? [])
const latest = computed(() => scans.value[0] ?? null)
const busy = computed(() => latest.value?.status === 'queued' || latest.value?.status === 'running')

const selectedId = computed<string | null>({
  get: () => {
    const picked = scans.value.find((scan) => scan.id === route.query.scan)
    return (picked ?? scans.value.find((scan) => scan.status === 'done'))?.id ?? null
  },
  set: (id) => router.replace({ query: { ...route.query, scan: id ?? undefined } }),
})

const selected = computed(() => scans.value.find((scan) => scan.id === selectedId.value) ?? null)

const userId = computed(() => auth.user.value?.id ?? '')
const subscription = useReactiveQuery(
  'scans.reportSubscription',
  () => ({ projectId: props.project.id, userId: userId.value }),
  { enabled: () => userId.value !== '' }
)
const subscribe = useReactiveMutation('scans.subscribeReport', {
  optimistic: (cache, args) =>
    cache.patch(
      ['scans.reportSubscription', { projectId: args.projectId, userId: userId.value }],
      (current) => ({ ...current, scope: args.scope })
    ),
})
const reportOptions = computed(() => [
  { value: 'none' as const, label: t('scans.report.weekly.none') },
  { value: 'project' as const, label: t('scans.report.weekly.project') },
  {
    value: 'client' as const,
    label: t('scans.report.weekly.client', { client: subscription.data.value?.clientName ?? '' }),
  },
])

const startUrls = computed(() =>
  overview.data.value?.startUrls.length
    ? overview.data.value.startUrls
    : (overview.data.value?.defaultStartUrls ?? [])
)

const setWeekly = (weekly: boolean) =>
  settings.mutate({
    projectId: props.project.id,
    startUrls: overview.data.value?.startUrls ?? [],
    weekly,
  })
</script>

<template>
  <PageActions v-if="access.canEdit.value">
    <Button
      variant="primary"
      :loading="request.isPending.value"
      :disabled="busy || !overview.data.value"
      data-scan-now
      @click="request.mutate({ projectId: project.id })"
    >
      <Icon name="lucide:scan-search" />
      {{ t('scans.scanNow') }}
    </Button>
  </PageActions>

  <SectionError
    v-if="overview.isError.value && !overview.data.value"
    :title="t('scans.loadError')"
    @retry="overview.refetch()"
  />

  <div
    v-else
    class="grid gap-3 lg:grid-cols-[minmax(0,1fr)_22rem] lg:grid-rows-[auto_1fr] lg:items-start"
  >
    <div
      class="grid min-w-0 content-start gap-3 max-lg:order-2 lg:col-start-1 lg:row-span-2 lg:row-start-1"
    >
      <template v-if="selectedId">
        <div
          v-if="selected"
          class="flex min-h-9 flex-wrap items-center justify-between gap-x-3 gap-y-2"
        >
          <p class="text-sm text-muted tabular-nums">
            {{
              t('scans.findingsOf', {
                date: dateTime(selected.finishedAt ?? selected.createdAt),
                pages: selected.pages,
                count: selected.pages,
              })
            }}
          </p>
          <ScanReportShare
            v-if="access.canEdit.value"
            :scan-id="selectedId"
          />
        </div>
        <ScanFindings
          :scan-id="selectedId"
          :project="project"
        />
      </template>
      <Skeleton
        v-else-if="overview.isPending.value"
        class="h-64 rounded-panel"
      />
      <EmptyState
        v-else
        icon="lucide:scan-search"
        :title="busy ? t('scans.empty.running') : t('scans.empty.title')"
        :description="t('scans.empty.description')"
      />
    </div>

    <StatPanel
      :title="t('scans.latest')"
      class="max-lg:order-1 lg:col-start-2 lg:row-start-1"
    >
      <div
        class="grid min-h-13 content-start gap-0.5"
        :data-scan-status="latest?.status ?? 'none'"
      >
        <Skeleton
          v-if="overview.isPending.value"
          class="h-7 w-48"
        />
        <template v-else-if="latest">
          <p class="flex items-center gap-2 text-lg font-semibold text-primary">
            <Icon
              v-if="busy"
              name="lucide:loader-circle"
              class="text-muted motion-safe:animate-spin"
              aria-hidden="true"
            />
            {{ t(`scans.status.${latest.status}`, { pages: latest.pages, count: latest.pages }) }}
          </p>
          <p class="text-sm text-muted tabular-nums">
            <template v-if="latest.status === 'queued'">{{
              t(`scans.waiting.${latest.driver}`)
            }}</template>
            <template v-else>{{ dateTime(latest.finishedAt ?? latest.createdAt) }}</template>
          </p>
          <p
            v-if="latest.status === 'failed' && latest.errors[0]"
            class="text-sm text-destructive select-text"
          >
            {{ latest.errors[0].message }}
          </p>
        </template>
        <p
          v-else
          class="text-lg font-semibold text-primary"
        >
          {{ t('scans.never') }}
        </p>
      </div>
    </StatPanel>

    <div class="grid min-w-0 content-start gap-3 max-lg:order-3 lg:col-start-2 lg:row-start-2">
      <StatPanel :title="t('scans.schedule')">
        <div class="grid gap-4">
          <div class="flex items-start justify-between gap-3">
            <label
              for="scan-weekly"
              class="grid gap-0.5 font-medium text-primary"
            >
              {{ t('scans.weekly') }}
              <span class="text-sm font-normal text-muted">{{ t('scans.weeklyHint') }}</span>
            </label>
            <Switch
              id="scan-weekly"
              class="mt-1"
              :model-value="overview.data.value?.weekly ?? true"
              :disabled="!access.canEdit.value || !overview.data.value"
              @update:model-value="setWeekly"
            />
          </div>
          <SelectField
            id="scan-report-weekly"
            name="report"
            class="border-t border-border pt-4"
            :label="t('scans.report.weekly.label')"
            :description="t('scans.report.weekly.hint')"
            :model-value="subscription.data.value?.scope ?? 'none'"
            :options="reportOptions"
            :disabled="!subscription.data.value"
            @update:model-value="
              (scope) => scope && subscribe.mutate({ projectId: project.id, scope })
            "
          />
          <div class="grid gap-1.5 border-t border-border pt-4">
            <div class="flex min-h-8 items-center justify-between gap-3">
              <p class="text-sm font-medium text-muted select-none">{{ t('scans.startUrls') }}</p>
              <Button
                v-if="access.canEdit.value && overview.data.value"
                variant="default"
                size="sm"
                @click="settingsOpen = true"
              >
                {{ t('scans.edit') }}
              </Button>
            </div>
            <ul class="grid gap-1">
              <li
                v-for="url in startUrls"
                :key="url"
                class="truncate text-primary select-text"
              >
                {{ url }}
              </li>
            </ul>
            <p
              v-if="overview.data.value && overview.data.value.startUrls.length === 0"
              class="text-sm text-pretty text-muted"
            >
              {{ t('scans.startUrlsDefault') }}
            </p>
          </div>
          <div
            v-if="project.parentId"
            class="grid gap-1.5 border-t border-border pt-4"
            data-basic-auth
          >
            <div class="flex min-h-8 items-center justify-between gap-3">
              <p class="text-sm font-medium text-muted select-none">
                {{ t('scans.basicAuth.title') }}
              </p>
              <Button
                v-if="access.canEdit.value && overview.data.value"
                variant="default"
                size="sm"
                @click="basicAuthOpen = true"
              >
                {{ t('scans.edit') }}
              </Button>
            </div>
            <p class="text-pretty text-primary">
              {{
                overview.data.value?.basicAuthUsername
                  ? t('scans.basicAuth.set', { username: overview.data.value.basicAuthUsername })
                  : t('scans.basicAuth.none')
              }}
            </p>
          </div>
        </div>
      </StatPanel>

      <StatPanel
        v-if="scans.length > 0"
        :title="t('scans.history')"
      >
        <ol class="-mx-2 -my-1 grid gap-0.5">
          <li
            v-for="scan in scans"
            :key="scan.id"
          >
            <button
              type="button"
              class="flex w-full cursor-pointer items-center justify-between gap-3 rounded-control px-2 py-2 text-left transition-colors duration-100 hover:bg-fill focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-default disabled:hover:bg-transparent aria-[current=true]:bg-fill"
              :aria-current="scan.id === selectedId ? 'true' : undefined"
              :disabled="scan.status !== 'done'"
              @click="selectedId = scan.id"
            >
              <span class="grid gap-0.5">
                <span class="font-medium text-primary tabular-nums">{{
                  dateTime(scan.finishedAt ?? scan.createdAt)
                }}</span>
                <span class="text-sm text-muted">
                  {{ t(`scans.status.${scan.status}`, { pages: scan.pages, count: scan.pages }) }}
                  · {{ t(`scans.trigger.${scan.trigger}`) }}
                </span>
              </span>
              <Badge
                v-if="scan.violations > 0"
                variant="destructive"
                size="sm"
                class="shrink-0 whitespace-nowrap tabular-nums"
              >
                {{ t('scans.violationCount', { count: scan.violations }) }}
              </Badge>
              <Icon
                v-else-if="scan.status === 'done'"
                name="lucide:check"
                class="shrink-0 text-success"
                :aria-label="t('scans.clean')"
              />
            </button>
          </li>
        </ol>
      </StatPanel>
    </div>

    <ScanSettingsDialog
      v-if="overview.data.value"
      v-model:open="settingsOpen"
      :project="project"
      :overview="overview.data.value"
    />
    <BasicAuthDialog
      v-if="overview.data.value && project.parentId"
      v-model:open="basicAuthOpen"
      :project="project"
      :overview="overview.data.value"
    />
  </div>
</template>
