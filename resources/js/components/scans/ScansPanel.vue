<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import ScanFindings from '~/components/scans/ScanFindings.vue'
import ScanSettingsDialog from '~/components/scans/ScanSettingsDialog.vue'
import { Badge } from '~/components/ui/badge'
import { Button } from '~/components/ui/button'
import { EmptyState } from '~/components/ui/empty-state'
import { Skeleton } from '~/components/ui/skeleton'
import { Switch } from '~/components/ui/switch'
import { useFormat } from '~/composables/useFormat'
import { useProjectAccess } from '~/composables/useProjectAccess'
import { useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * A project's scans: the latest one and a way to start the next, how the
 * project is scanned, the history, and the findings of the scan picked
 * there. The picked scan is in the URL, so a link opens the same one.
 */
const props = defineProps<{ project: App.Data.ProjectData }>()

const { t } = useI18n()
const { dateTime } = useFormat()
const route = useRoute()
const router = useRouter()
const access = useProjectAccess(() => props.project)

const overview = useReactiveQuery('scans.overview', () => ({ projectId: props.project.id }))
const request = useReactiveMutation('scans.request')
const settings = useReactiveMutation('scans.updateSettings')
const settingsOpen = ref(false)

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
  <div
    class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem] lg:grid-rows-[auto_auto_1fr] lg:items-start"
  >
    <section
      class="grid gap-4 rounded-panel border border-panel-border bg-panel p-5 lg:col-start-2"
    >
      <div class="grid gap-1">
        <p class="text-sm text-muted">{{ t('scans.latest') }}</p>
        <Skeleton
          v-if="overview.isPending.value"
          class="h-7 w-48"
        />
        <template v-else-if="latest">
          <p class="text-lg font-semibold text-primary">
            {{ t(`scans.status.${latest.status}`, { pages: latest.pages }) }}
          </p>
          <p class="text-sm text-muted">
            <template v-if="latest.status === 'queued'">{{
              t(`scans.waiting.${latest.driver}`)
            }}</template>
            <template v-else>{{ dateTime(latest.finishedAt ?? latest.createdAt) }}</template>
          </p>
          <p
            v-if="latest.status === 'failed' && latest.errors[0]"
            class="text-sm text-destructive-foreground"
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
      <Button
        v-if="access.canEdit.value"
        variant="accent"
        class="justify-self-start"
        :loading="request.isPending.value"
        :disabled="busy"
        @click="request.mutate({ projectId: project.id })"
      >
        <Icon name="lucide:scan-search" />
        {{ t('scans.scanNow') }}
      </Button>
    </section>

    <div class="grid content-start gap-6 lg:col-start-1 lg:row-span-3 lg:row-start-1">
      <ScanFindings
        v-if="selectedId"
        :scan-id="selectedId"
        :project="project"
      />
      <Skeleton
        v-else-if="overview.isPending.value"
        class="h-64 rounded-panel"
      />
      <EmptyState
        v-else
        icon="lucide:cookie"
        :title="t('scans.empty.title')"
        :description="t('scans.empty.description')"
      />
    </div>

    <section
      class="grid gap-4 rounded-panel border border-panel-border bg-panel p-5 lg:col-start-2"
    >
      <div class="flex items-center justify-between gap-3">
        <label
          for="scan-weekly"
          class="grid gap-0.5 text-sm font-medium text-primary"
        >
          {{ t('scans.weekly') }}
          <span class="font-normal text-muted">{{ t('scans.weeklyHint') }}</span>
        </label>
        <Switch
          id="scan-weekly"
          :model-value="overview.data.value?.weekly ?? true"
          :disabled="!access.canEdit.value || !overview.data.value"
          @update:model-value="setWeekly"
        />
      </div>
      <div class="grid gap-1.5">
        <div class="flex items-center justify-between gap-3">
          <p class="text-sm font-medium text-primary">{{ t('scans.startUrls') }}</p>
          <Button
            v-if="access.canEdit.value && overview.data.value"
            variant="ghost"
            size="sm"
            @click="settingsOpen = true"
          >
            {{ t('scans.edit') }}
          </Button>
        </div>
        <ul class="grid gap-1 text-sm">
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
          class="text-sm text-muted"
        >
          {{ t('scans.startUrlsDefault') }}
        </p>
      </div>
    </section>

    <section
      v-if="scans.length > 0"
      class="grid content-start gap-2 lg:col-start-2"
    >
      <h3 class="text-sm font-medium text-primary">{{ t('scans.history') }}</h3>
      <ol class="divide-y divide-border/60 rounded-panel border border-panel-border bg-panel">
        <li
          v-for="scan in scans"
          :key="scan.id"
        >
          <button
            type="button"
            class="flex w-full items-center justify-between gap-3 px-4 py-2.5 text-left text-sm transition-colors duration-100 hover:bg-secondary/60 disabled:cursor-default"
            :class="scan.id === selectedId ? 'bg-secondary/70' : ''"
            :aria-current="scan.id === selectedId ? 'true' : undefined"
            :disabled="scan.status !== 'done'"
            @click="selectedId = scan.id"
          >
            <span class="grid gap-0.5">
              <span class="font-medium text-primary tabular-nums">{{
                dateTime(scan.finishedAt ?? scan.createdAt)
              }}</span>
              <span class="text-muted">
                {{ t(`scans.status.${scan.status}`, { pages: scan.pages }) }}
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
              class="text-success"
              :aria-label="t('scans.clean')"
            />
          </button>
        </li>
      </ol>
    </section>

    <ScanSettingsDialog
      v-if="overview.data.value"
      v-model:open="settingsOpen"
      :project="project"
      :overview="overview.data.value"
    />
  </div>
</template>
