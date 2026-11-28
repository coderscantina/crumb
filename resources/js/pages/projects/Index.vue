<script setup lang="ts">
import { toast } from 'vue-sonner'

import PageActions from '~/components/app/PageActions.vue'
import Icon from '~/components/Icon.vue'
import ProjectListTable from '~/components/project-list/ProjectListTable.vue'
import { Button } from '~/components/ui/button'
import {
  SavedViews,
  TableFilter,
  TableSegments,
  TableToolbar,
  type FilterField,
  type TableSegment,
} from '~/components/ui/data-table'
import { EmptyState } from '~/components/ui/empty-state'
import TablePaginationFooter from '~/components/ui/TablePaginationFooter.vue'
import { useAuth } from '~/composables/useAuth'
import { usePageMeta } from '~/composables/usePageMeta'
import { useSavedViews } from '~/composables/useSavedViews'
import { useScope } from '~/composables/useScope'
import { useTableQueryState } from '~/composables/useTableQueryState'
import { hasAbilityRequirement } from '~/lib/access-control'
import {
  buildProjectRows,
  countProjectSegments,
  filterProjectRows,
  PROJECT_SEGMENTS,
  sortProjectRows,
  type ProjectSegment,
  type ScanHealth,
} from '~/lib/project-list'
import { useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { toastError } from '~/lib/toast-error'
import { useI18n } from '~/plugins/i18n'

/**
 * Every banner the agency runs, or a client's own when one of its people
 * signs in: where each stands, what its last scan says and how visitors
 * answer it. Search, the segments, the filter chips, the sort and the page
 * live in the URL, so a narrowed list can be linked and saved as a view.
 * `?client=` is the same parameter the scope selector writes.
 */
const { t } = useI18n()
const auth = useAuth()
const scope = useScope()

/** A client's person: the list is their client's and names no client column. */
const ownClient = computed(() => auth.me.value?.client ?? null)
const seesConsent = computed(() => hasAbilityRequirement(auth.me.value, 'consent.view'))

const table = useTableQueryState({
  defaultSort: { column: 'name', direction: 'asc' },
  defaultPerPage: 25,
  filterKeys: ['status', 'client', 'scan'],
  searchDebounce: 150,
})
const views = useSavedViews({ scope: 'projects', table })

const narrowed = computed(() => (ownClient.value ? null : scope.client.value))

usePageMeta(() => ({
  title: t('projects.title'),
  description: narrowed.value
    ? t('projects.ofClient', { client: narrowed.value.name })
    : t('projects.description'),
}))

// The same questions the scope selector and the dashboard ask, so the list
// shares their subscriptions and opens with what they already hold.
const args = () => ({ clientId: ownClient.value?.id ?? null })
const projects = useReactiveQuery('projects.list', args, { list: true })
const attention = useReactiveQuery('projects.attention', args, { list: true })
const consent = useReactiveQuery(
  'projects.consent',
  () => ({ ...args(), days: 30 as const, all: true }),
  { list: true, enabled: seesConsent }
)

const all = computed(() =>
  buildProjectRows(projects.data.value ?? [], attention.data.value, consent.data.value)
)

const isSegment = (value: string | undefined): value is ProjectSegment =>
  PROJECT_SEGMENTS.some((segment) => segment === value)

/** The segment picker writes the `status` parameter, next to the chips. */
const segment = computed<ProjectSegment>({
  get: () => (isSegment(table.filters.value.status) ? table.filters.value.status : 'all'),
  set: (value) => {
    const { status: _status, ...rest } = table.filters.value
    table.filters.value = value === 'all' ? rest : { ...rest, status: value }
  },
})

const SCAN_FILTERS: ScanHealth[] = ['violations', 'failed', 'missing', 'stale', 'clean']

const filterFields = computed<FilterField[]>(() => [
  ...(ownClient.value
    ? []
    : [
        {
          id: 'client',
          label: t('projects.fields.client'),
          type: 'select' as const,
          operators: ['eq'] as const,
          options: scope.clients.value.map((client) => ({ value: client.id, label: client.name })),
        },
      ]),
  {
    id: 'scan',
    label: t('projects.list.columns.scan'),
    type: 'select',
    operators: ['eq'],
    options: SCAN_FILTERS.map((value) => ({
      value,
      label: t(`projects.list.scanFilter.${value}`),
    })),
  },
])

/** The chips of the toolbar: everything but the segment, which has its own control. */
const chips = computed<Record<string, string>>({
  get: () => {
    const { status: _status, ...rest } = table.filters.value
    return rest
  },
  set: (value) => {
    const status = table.filters.value.status
    table.filters.value = status ? { ...value, status } : value
  },
})

const scanFilter = computed(
  () => SCAN_FILTERS.find((value) => value === table.filters.value.scan) ?? null
)

/** Narrowed by everything but the segment, so each segment can say how many it holds. */
const searched = computed(() =>
  filterProjectRows(all.value, {
    segment: 'all',
    search: table.params.value.q ? String(table.params.value.q) : '',
    clientId: ownClient.value ? null : scope.filteredClientId.value,
    scan: scanFilter.value,
  })
)
const counts = computed(() => countProjectSegments(searched.value))

const segments = computed<TableSegment<ProjectSegment>[]>(() =>
  PROJECT_SEGMENTS.map((value) => ({
    value,
    label: t(`projects.list.segments.${value}`),
    count: counts.value[value],
  }))
)

const filtered = computed(() =>
  sortProjectRows(
    filterProjectRows(searched.value, {
      segment: segment.value,
      search: '',
      clientId: null,
      scan: null,
    }),
    table.sort.value
  )
)

const lastPage = computed(() => Math.max(1, Math.ceil(filtered.value.length / table.perPage.value)))
const page = computed(() => Math.min(table.page.value, lastPage.value))
const rows = computed(() => {
  const from = (page.value - 1) * table.perPage.value
  return filtered.value.slice(from, from + table.perPage.value)
})
const meta = computed(() => ({
  current_page: page.value,
  last_page: lastPage.value,
  per_page: table.perPage.value,
  total: filtered.value.length,
  from: filtered.value.length ? (page.value - 1) * table.perPage.value + 1 : null,
  to: Math.min(page.value * table.perPage.value, filtered.value.length),
}))

// Ticked rows, across pages and filters, until the action ran or they are cleared.
const selected = ref(new Set<string>())
const selectable = computed(
  () => ownClient.value === null && hasAbilityRequirement(auth.me.value, 'projects.manage')
)

const toggle = (id: string, checked: boolean) => {
  const next = new Set(selected.value)
  if (checked) next.add(id)
  else next.delete(id)
  selected.value = next
}

const toggleAll = (checked: boolean) => {
  const next = new Set(selected.value)
  for (const row of rows.value) {
    if (checked) next.add(row.id)
    else next.delete(row.id)
  }
  selected.value = next
}

// A project that left the list (deleted, or moved out of the person's reach) is no longer ticked.
watch(all, (list) => {
  if (selected.value.size === 0) return
  const ids = new Set(list.map((row) => row.id))
  const kept = [...selected.value].filter((id) => ids.has(id))
  if (kept.length !== selected.value.size) selected.value = new Set(kept)
})

const requestScan = useReactiveMutation('scans.request')
const scanning = ref(false)

/** One request per project, one after the other: each takes a lock on its project. */
const scanSelected = async () => {
  scanning.value = true
  const ids = [...selected.value]
  let failed = 0
  let lastError: unknown
  for (const projectId of ids) {
    try {
      await requestScan.mutateAsync({ projectId })
    } catch (error) {
      failed++
      lastError = error
    }
  }
  scanning.value = false
  selected.value = new Set()

  const queued = ids.length - failed
  if (queued > 0) toast.success(t('projects.list.scanQueued', { count: queued }))
  if (failed > 0) toastError(t, 'projects.list.scanFailed', lastError)
}

const loading = computed(() => projects.isPending.value)
const hasProjects = computed(() => all.value.length > 0)

const empty = computed(() => {
  if (table.isFiltered.value) {
    return {
      title: t('projects.list.empty.filtered'),
      description: t('projects.list.empty.filteredHint'),
    }
  }
  if (narrowed.value) {
    return { title: t('projects.emptyClient', { client: narrowed.value.name }) }
  }
  return {
    title: t('projects.empty'),
    description: scope.canCreateProject.value ? t('projects.list.empty.hint') : undefined,
  }
})
</script>

<template>
  <div class="grid gap-4">
    <PageActions v-if="scope.canCreateProject.value">
      <Button
        variant="accent"
        @click="scope.creating.value = 'project'"
      >
        <Icon name="lucide:plus" />
        {{ t('projects.create') }}
      </Button>
    </PageActions>

    <EmptyState
      v-if="projects.isError.value && !projects.data.value"
      icon="lucide:triangle-alert"
      tone="error"
      :title="t('projects.listError')"
    >
      <Button
        variant="accent"
        @click="projects.refetch()"
      >
        {{ t('errorBoundary.retry') }}
      </Button>
    </EmptyState>

    <template v-else>
      <TableToolbar v-if="loading || hasProjects">
        <template #lead>
          <TableSegments
            v-model="segment"
            :segments="segments"
          />
        </template>

        <TableFilter
          v-model="chips"
          v-model:search="table.search.value"
          :fields="filterFields"
          :placeholder="t('projects.list.search')"
        />

        <template #actions>
          <SavedViews
            :views="views"
            :dirty="table.isFiltered.value || Object.keys(table.snapshot.value).length > 0"
          />
        </template>
      </TableToolbar>

      <div class="grid gap-3">
        <ProjectListTable
          v-model:sort="table.sort.value"
          :rows="rows"
          :loading="loading"
          :single-client="ownClient !== null || narrowed !== null"
          :selectable="selectable"
          :selected="selected"
          :scanning="scanning"
          :empty-title="empty.title"
          :empty-description="empty.description"
          @toggle="toggle"
          @toggle-all="toggleAll"
          @scan="scanSelected"
          @clear="selected = new Set()"
        >
          <template #empty>
            <Button
              v-if="table.isFiltered.value"
              @click="table.reset()"
            >
              {{ t('projects.list.empty.reset') }}
            </Button>
            <Button
              v-else-if="scope.canCreateProject.value"
              variant="accent"
              @click="scope.creating.value = 'project'"
            >
              <Icon name="lucide:plus" />
              {{ t('projects.create') }}
            </Button>
          </template>
        </ProjectListTable>
        <TablePaginationFooter
          v-if="filtered.length > 25"
          v-model:current-page="table.page.value"
          v-model:per-page="table.perPage.value"
          :meta="meta"
          :page-size-options="[25, 50, 100]"
        />
      </div>
    </template>
  </div>
</template>
