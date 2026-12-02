<script setup lang="ts">
import { api } from '~/api'
import { Badge } from '~/components/ui/badge'
import { Button } from '~/components/ui/button'
import { type ExportFormat, TableExport } from '~/components/ui/data-table'
import { InputField, SelectField } from '~/components/ui/form'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '~/components/ui/table'
import TableEmptyRow from '~/components/ui/TableEmptyRow.vue'
import TableLoadingRow from '~/components/ui/TableLoadingRow.vue'
import { useAuth } from '~/composables/useAuth'
import { useFormat } from '~/composables/useFormat'
import { useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * A project's latest consent records, newest first, a page at a time: the
 * export's columns on screen, narrowed by days, outcome and region. The
 * project, the filters and the page are in the URL. Export takes the same
 * filters, so the file holds what the list shows.
 */
const { t, te, locale } = useI18n()
const { dateTime } = useFormat()
const auth = useAuth()
const route = useRoute()
const router = useRouter()

const OUTCOMES: App.Enums.ConsentOutcome[] = ['accepted', 'rejected', 'partial']
const ALL = 'all'

const ownClient = computed(() => auth.me.value?.client?.id ?? null)
const projects = useReactiveQuery('projects.list', () => ({ clientId: ownClient.value }), {
  list: true,
})

const param = (key: string) => {
  const value = route.query[key]
  return typeof value === 'string' && value !== '' ? value : null
}
const write = (changes: Record<string, string | number | null>) =>
  router.replace({
    query: { ...route.query, page: undefined, ...changes },
    hash: route.hash,
  })

const projectId = computed(() => param('project') ?? projects.data.value?.[0]?.id ?? null)
const from = computed(() => param('from') ?? '')
const to = computed(() => param('to') ?? '')
const outcome = computed(() => {
  const value = param('outcome')
  return OUTCOMES.find((candidate) => candidate === value) ?? null
})
const region = computed(() => param('region'))
const page = computed(() => Math.max(1, Number(param('page') ?? 1) || 1))
const filtered = computed(() => Boolean(from.value || to.value || outcome.value || region.value))

const list = useReactiveQuery(
  'consentRecords.list',
  () => ({
    projectId: projectId.value ?? '',
    from: from.value || null,
    to: to.value || null,
    outcome: outcome.value,
    region: region.value,
    page: page.value,
  }),
  { enabled: () => projectId.value !== null }
)
const stats = useReactiveQuery(
  'consentRecords.stats',
  () => ({ projectId: projectId.value, clientId: null, days: 365 }),
  { enabled: () => projectId.value !== null }
)

const rows = computed(() => list.data.value?.data ?? [])
const withTcf = computed(() => rows.value.some((record) => record.tcString !== null))
const columns = computed(() => (withTcf.value ? 8 : 7))

const regionNames = computed(() => new Intl.DisplayNames([locale.value], { type: 'region' }))
const regionName = (code: string) => {
  const [country = code, part] = code.split('-')
  const name = regionNames.value.of(country) ?? country
  return part ? `${name}, ${part}` : name
}

const projectOptions = computed(() =>
  (projects.data.value ?? []).map((project) => ({
    value: project.id,
    label: ownClient.value ? project.name : `${project.clientName} · ${project.name}`,
  }))
)
const outcomeOptions = computed(() => [
  { value: ALL, label: t('consent.records.allOutcomes') },
  ...OUTCOMES.map((value) => ({ value, label: t(`consent.records.outcomes.${value}`) })),
])
/** The regions this project's records came from over the last year, and "none". */
const regionOptions = computed(() => [
  { value: ALL, label: t('consent.records.allRegions') },
  ...(stats.data.value?.regions ?? [])
    .filter((segment) => /^[A-Z]{2}(-[A-Z0-9]{1,3})?$/.test(segment.segment))
    .map((segment) => ({ value: segment.segment, label: regionName(segment.segment) }))
    .toSorted((a, b) => a.label.localeCompare(b.label)),
  { value: 'none', label: t('consent.records.noRegion') },
])

const category = (key: string) =>
  te(`projects.categories.${key}`) ? t(`projects.categories.${key}`) : key
/** Categories by name, then the services accepted on their own by key, as the record stores them. */
const names = (keys: string[], services: string[] = []) =>
  [...keys.map(category), ...services].join(', ') || '–'
/** One side of a choice; "All" when the other side is empty, the categories otherwise. */
const side = (keys: string[], other: string[], services: string[] = []) =>
  keys.length > 0 && other.length === 0 ? t('consent.records.all') : names(keys, services)

const download = (format: ExportFormat) => {
  if (projectId.value === null) return Promise.reject(new Error(t('consent.records.noProject')))
  return api.consentRecords.export(
    {
      projectId: projectId.value,
      from: from.value,
      to: to.value,
      outcome: outcome.value ?? undefined,
      region: region.value ?? undefined,
    },
    format
  )
}

const first = computed(() => (page.value - 1) * (list.data.value?.perPage ?? 25) + 1)
</script>

<template>
  <section
    id="records"
    aria-labelledby="records-title"
    class="grid scroll-mt-24 gap-4"
  >
    <header class="flex flex-wrap items-end justify-between gap-3">
      <div class="grid gap-1">
        <h2
          id="records-title"
          class="text-base font-semibold text-primary"
        >
          {{ t('consent.records.title') }}
        </h2>
        <p class="text-sm text-pretty text-muted">{{ t('consent.records.description') }}</p>
      </div>
      <TableExport
        :download="download"
        :disabled="projectId === null"
        labelled
      />
    </header>

    <div
      class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(0,1.4fr)_repeat(4,minmax(0,1fr))] lg:items-end"
    >
      <SelectField
        id="records-project"
        :model-value="projectId ?? undefined"
        name="project"
        :label="t('consent.fields.project')"
        :options="projectOptions"
        :empty-text="t('consent.records.noProjects')"
        class="sm:col-span-2 lg:col-span-1"
        @update:model-value="(value) => write({ project: value ?? null })"
      />
      <InputField
        id="records-from"
        :model-value="from"
        name="from"
        type="date"
        :label="t('consent.export.from')"
        @update:model-value="(value) => write({ from: value || null })"
      />
      <InputField
        id="records-to"
        :model-value="to"
        name="to"
        type="date"
        :label="t('consent.export.to')"
        @update:model-value="(value) => write({ to: value || null })"
      />
      <SelectField
        id="records-outcome"
        :model-value="outcome ?? ALL"
        name="outcome"
        :label="t('consent.records.outcome')"
        :options="outcomeOptions"
        @update:model-value="(value) => write({ outcome: value === ALL ? null : value })"
      />
      <SelectField
        id="records-region"
        :model-value="region ?? ALL"
        name="region"
        :label="t('consent.records.region')"
        :options="regionOptions"
        @update:model-value="(value) => write({ region: value === ALL ? null : value })"
      />
    </div>

    <div class="@container grid gap-3">
      <Table
        :label="t('consent.records.title')"
        data-records-list
      >
        <TableHeader>
          <TableRow>
            <TableHead class="w-0 whitespace-nowrap">{{
              t('consent.fields.recordedAt')
            }}</TableHead>
            <TableHead>{{ t('consent.fields.consentId') }}</TableHead>
            <TableHead>{{ t('consent.fields.accepted') }}</TableHead>
            <TableHead>{{ t('consent.fields.rejected') }}</TableHead>
            <TableHead class="whitespace-nowrap">{{ t('consent.fields.mode') }}</TableHead>
            <TableHead class="whitespace-nowrap @max-5xl:hidden">{{
              t('consent.fields.version')
            }}</TableHead>
            <TableHead class="whitespace-nowrap @max-4xl:hidden">{{
              t('consent.fields.network')
            }}</TableHead>
            <TableHead
              v-if="withTcf"
              class="@max-5xl:hidden"
              >{{ t('consent.fields.tcString') }}</TableHead
            >
          </TableRow>
        </TableHeader>
        <TableBody>
          <TableLoadingRow
            v-if="!list.data.value && (list.isPending.value || projects.isPending.value)"
            :colspan="columns"
            :rows="5"
          />
          <TableEmptyRow
            v-else-if="rows.length === 0"
            :colspan="columns"
            :label="
              projectId === null
                ? t('consent.records.noProjects')
                : filtered
                  ? t('consent.records.emptyFiltered')
                  : t('consent.records.empty')
            "
          >
            <template
              v-if="filtered"
              #actions
            >
              <Button
                size="sm"
                @click="write({ from: null, to: null, outcome: null, region: null })"
              >
                {{ t('consent.records.showAll') }}
              </Button>
            </template>
          </TableEmptyRow>
          <TableRow
            v-for="record in rows"
            :key="record.id"
            data-record
          >
            <TableCell class="font-medium whitespace-nowrap text-primary tabular-nums">
              {{ dateTime(record.recordedAt) }}
              <Badge
                v-if="record.test"
                variant="info"
                size="sm"
                class="ml-1.5"
                data-record-test
              >
                {{ t('consent.records.test') }}
              </Badge>
            </TableCell>
            <TableCell
              :label="t('consent.fields.consentId')"
              class="min-w-24 sm:max-w-0"
            >
              <span class="block truncate text-muted tabular-nums select-text">{{
                record.consentId
              }}</span>
            </TableCell>
            <TableCell
              :label="t('consent.fields.accepted')"
              class="min-w-24 sm:max-w-0"
            >
              <span
                class="block truncate"
                :title="names(record.accepted, record.services)"
                >{{ side(record.accepted, record.rejected, record.services) }}</span
              >
            </TableCell>
            <TableCell
              :label="t('consent.fields.rejected')"
              class="min-w-24 sm:max-w-0 text-muted"
            >
              <span
                class="block truncate"
                :title="names(record.rejected)"
                >{{ side(record.rejected, [...record.accepted, ...record.services]) }}</span
              >
            </TableCell>
            <TableCell
              :label="t('consent.fields.mode')"
              class="whitespace-nowrap text-muted"
            >
              {{ t(`consent.modes.${record.mode}`) }}
              <template v-if="record.region"> · {{ record.region }}</template>
              <template v-if="record.gpc"> · GPC</template>
            </TableCell>
            <TableCell
              :label="t('consent.fields.version')"
              class="text-muted tabular-nums @max-5xl:hidden"
            >
              {{ record.configVersion }}
            </TableCell>
            <TableCell
              :label="t('consent.fields.network')"
              class="whitespace-nowrap text-muted tabular-nums @max-4xl:hidden"
            >
              {{ record.ip ?? '–' }} · {{ record.browser }}
            </TableCell>
            <TableCell
              v-if="withTcf"
              :label="t('consent.fields.tcString')"
              class="max-w-40 @max-5xl:hidden"
            >
              <span class="block truncate text-muted select-text">{{
                record.tcString ?? '–'
              }}</span>
            </TableCell>
          </TableRow>
        </TableBody>
      </Table>

      <nav
        v-if="rows.length > 0 || page > 1"
        class="flex items-center justify-between gap-3 text-sm text-muted"
        :aria-label="t('consent.records.pages')"
      >
        <p class="tabular-nums">
          {{ t('consent.records.range', { from: first, to: first + rows.length - 1 }) }}
        </p>
        <div class="flex gap-2">
          <Button
            size="sm"
            :disabled="page === 1"
            @click="write({ page: page - 1 === 1 ? null : page - 1 })"
          >
            {{ t('consent.records.newer') }}
          </Button>
          <Button
            size="sm"
            :disabled="!list.data.value?.hasMore"
            data-records-older
            @click="write({ page: page + 1 })"
          >
            {{ t('consent.records.older') }}
          </Button>
        </div>
      </nav>
    </div>
  </section>
</template>
