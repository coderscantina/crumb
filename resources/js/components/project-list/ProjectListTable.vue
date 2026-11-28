<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import Sparkline from '~/components/stats/Sparkline.vue'
import { Button } from '~/components/ui/button'
import { Checkbox } from '~/components/ui/checkbox'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
  TableSortableHead,
} from '~/components/ui/table'
import TableEmptyRow from '~/components/ui/TableEmptyRow.vue'
import TableLoadingRow from '~/components/ui/TableLoadingRow.vue'
import { useStatsFormat } from '~/composables/useConsentStats'
import type { TableSort } from '~/composables/useTableQueryState'
import type { ProjectRow, ProjectState, ScanHealth } from '~/lib/project-list'
import { projectRoute } from '~/lib/project-routes'
import { useI18n } from '~/plugins/i18n'

/**
 * The projects as rows: the project and its domains, its client, where the
 * banner stands, what the last scan says, and the opt-in rate with the
 * choices of the last 30 days. A healthy project is plain text; only what
 * needs someone takes a colour. Ticking rows turns the header into the bar
 * of what can be done with them, so nothing moves.
 */
const props = defineProps<{
  rows: ProjectRow[]
  loading: boolean
  /** Hides the client column: the list is one client's. */
  singleClient: boolean
  /** Whether rows can be ticked for the bulk action. */
  selectable: boolean
  /** The ids on this page that are ticked. */
  selected: ReadonlySet<string>
  scanning: boolean
  emptyTitle: string
  emptyDescription?: string
}>()

const emit = defineEmits<{
  toggle: [id: string, checked: boolean]
  toggleAll: [checked: boolean]
  scan: []
  clear: []
}>()

const sort = defineModel<TableSort>('sort', { required: true })

const { t } = useI18n()
const format = useStatsFormat()

const columns = computed(() => (props.singleClient ? 5 : 6))
const allSelected = computed(
  () => props.rows.length > 0 && props.rows.every((row) => props.selected.has(row.id))
)
const someSelected = computed(() => props.selected.size > 0)

/** Only a state that waits on someone carries a mark; live is plain text. */
const STATE_ICON: Partial<Record<ProjectState, string>> = {
  approval: 'lucide:hourglass',
  changed: 'lucide:upload',
}

const SCAN: Record<ScanHealth, { icon: string; tone: string }> = {
  violations: { icon: 'lucide:shield-alert', tone: 'text-destructive' },
  failed: { icon: 'lucide:circle-x', tone: 'text-destructive' },
  missing: { icon: 'lucide:scan-search', tone: 'text-muted' },
  stale: { icon: 'lucide:history', tone: 'text-muted' },
  clean: { icon: 'lucide:check', tone: 'text-muted' },
  none: { icon: '', tone: 'text-muted' },
}

const scanText = (row: ProjectRow) =>
  row.scan === 'violations'
    ? t('projects.list.scan.violations', { count: row.violations })
    : t(`projects.list.scan.${row.scan}`)
</script>

<template>
  <div class="@container">
    <Table :label="t('projects.title')">
      <TableHeader>
        <TableRow>
          <TableHead
            v-if="someSelected"
            :colspan="columns"
          >
            <div class="flex items-center gap-3">
              <Checkbox
                :model-value="allSelected ? true : 'indeterminate'"
                :aria-label="t('projects.list.selectAll')"
                @update:model-value="emit('toggleAll', $event === true)"
              >
                <Icon :name="allSelected ? 'lucide:check' : 'lucide:minus'" />
              </Checkbox>
              <span
                class="font-medium text-primary tabular-nums"
                aria-live="polite"
              >
                {{ t('projects.list.selected', { count: selected.size }) }}
              </span>
              <Button
                size="sm"
                :loading="scanning"
                @click="emit('scan')"
              >
                <Icon name="lucide:scan-search" />
                {{ t('projects.list.scanSelected') }}
              </Button>
              <Button
                variant="ghost"
                size="sm"
                @click="emit('clear')"
              >
                {{ t('projects.list.clearSelection') }}
              </Button>
            </div>
          </TableHead>
          <template v-else>
            <TableSortableHead
              v-model="sort"
              column="name"
            >
              <span class="flex items-center gap-3">
                <Checkbox
                  v-if="selectable"
                  :model-value="false"
                  :aria-label="t('projects.list.selectAll')"
                  :disabled="rows.length === 0"
                  @click.stop
                  @update:model-value="emit('toggleAll', $event === true)"
                />
                {{ t('projects.list.columns.project') }}
              </span>
            </TableSortableHead>
            <TableSortableHead
              v-if="!singleClient"
              v-model="sort"
              column="client"
              class="@max-3xl:hidden"
            >
              {{ t('projects.fields.client') }}
            </TableSortableHead>
            <TableSortableHead
              v-model="sort"
              column="state"
            >
              {{ t('projects.list.columns.banner') }}
            </TableSortableHead>
            <TableSortableHead
              v-model="sort"
              column="scan"
            >
              {{ t('projects.list.columns.scan') }}
            </TableSortableHead>
            <TableSortableHead
              v-model="sort"
              column="optIn"
              align="end"
            >
              <span class="@max-3xl:hidden">{{ t('projects.list.columns.optIn') }}</span>
              <span
                class="@3xl:hidden"
                :title="t('projects.list.columns.optIn')"
              >
                {{ t('dashboard.projects.optIn') }}
              </span>
            </TableSortableHead>
            <TableSortableHead
              v-model="sort"
              column="records"
              align="end"
              class="@max-5xl:hidden"
            >
              {{ t('projects.list.columns.choices') }}
            </TableSortableHead>
          </template>
        </TableRow>
      </TableHeader>
      <TableBody>
        <TableLoadingRow
          v-if="loading"
          :colspan="columns"
          :rows="5"
        />
        <TableEmptyRow
          v-else-if="rows.length === 0"
          :colspan="columns"
          :label="emptyTitle"
          :description="emptyDescription"
        >
          <template #actions>
            <slot name="empty" />
          </template>
        </TableEmptyRow>
        <TableRow
          v-for="row in rows"
          :key="row.id"
          :data-state="selected.has(row.id) ? 'selected' : undefined"
          class="cursor-pointer"
          @click="$router.push(projectRoute(row.id))"
        >
          <TableCell>
            <div class="flex min-w-0 items-center gap-3">
              <Checkbox
                v-if="selectable"
                class="max-sm:hidden"
                :model-value="selected.has(row.id)"
                :aria-label="t('projects.list.select', { project: row.name })"
                @click.stop
                @update:model-value="emit('toggle', row.id, $event === true)"
              />
              <div class="grid min-w-0 @3xl:min-w-40">
                <RouterLink
                  :to="projectRoute(row.id)"
                  class="truncate rounded-sm font-medium text-primary hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                  @click.stop
                >
                  {{ row.name }}
                </RouterLink>
                <span class="truncate text-sm text-muted select-text">
                  {{ row.domains.join(', ') || t('projects.list.noDomains') }}
                </span>
              </div>
            </div>
          </TableCell>
          <TableCell
            v-if="!singleClient"
            :label="t('projects.fields.client')"
            class="max-w-44 truncate text-muted max-sm:hidden! @max-3xl:hidden"
          >
            {{ row.clientName }}
          </TableCell>
          <TableCell :label="t('projects.list.columns.banner')">
            <span
              :title="
                row.liveVersion === null
                  ? undefined
                  : t('projects.state.live', { version: row.liveVersion })
              "
              class="inline-flex items-center gap-1.5 whitespace-nowrap"
              :class="row.state === 'draft' ? 'text-muted' : 'text-foreground'"
            >
              <Icon
                v-if="STATE_ICON[row.state]"
                :name="STATE_ICON[row.state] ?? ''"
                size="16"
                class="text-warning"
                aria-hidden="true"
              />
              {{ t(`projects.list.state.${row.state}`) }}
            </span>
            <!-- Every reason a project is under "Needs attention" shows in its row. -->
            <RouterLink
              v-if="row.uncheckedLocales > 0"
              :to="projectRoute(row.id, 'texts')"
              class="mt-0.5 flex items-center gap-1.5 rounded-sm text-sm text-muted hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring @3xl:whitespace-nowrap"
              @click.stop
            >
              <Icon
                name="lucide:languages"
                size="16"
                aria-hidden="true"
              />
              {{ t('projects.list.unchecked', { count: row.uncheckedLocales }) }}
            </RouterLink>
          </TableCell>
          <TableCell :label="t('projects.list.columns.scan')">
            <span
              v-if="row.scan === 'none' && row.missingDomains === 0"
              class="text-muted/60 max-sm:hidden"
              aria-hidden="true"
            >
              –
            </span>
            <span
              v-else
              class="flex flex-wrap items-center gap-x-3 gap-y-0.5"
            >
              <RouterLink
                v-if="row.scan !== 'none'"
                :to="projectRoute(row.id, 'scans')"
                class="flex items-center gap-1.5 rounded-sm hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring @3xl:whitespace-nowrap"
                :class="row.scan === 'clean' ? 'text-muted' : 'text-foreground'"
                @click.stop
              >
                <Icon
                  :name="SCAN[row.scan].icon"
                  size="16"
                  :class="SCAN[row.scan].tone"
                  aria-hidden="true"
                />
                {{ scanText(row) }}
              </RouterLink>
              <span
                v-if="row.missingDomains > 0"
                class="flex items-center gap-1.5 text-foreground @3xl:whitespace-nowrap"
              >
                <Icon
                  name="lucide:unplug"
                  size="16"
                  class="text-destructive"
                  aria-hidden="true"
                />
                {{ t('projects.list.scan.install', { count: row.missingDomains }) }}
              </span>
            </span>
          </TableCell>
          <TableCell
            :label="t('projects.list.columns.optIn')"
            class="sm:w-0"
          >
            <div class="flex items-center justify-end gap-3">
              <Sparkline
                v-if="row.trend"
                :values="row.trend"
                color="var(--series-1)"
                from-zero
                class="w-20! shrink-0 @max-4xl:hidden"
              />
              <span
                class="w-14 text-right tabular-nums max-sm:w-auto"
                :class="row.optIn === null ? 'text-muted/60' : 'font-semibold text-primary'"
              >
                {{ row.optIn === null ? '–' : format.percent(row.optIn) }}
              </span>
              <span
                v-if="row.optIn !== null"
                class="text-muted sm:hidden"
              >
                {{ t('projects.list.optInShort') }}
              </span>
            </div>
          </TableCell>
          <TableCell
            :label="t('projects.list.columns.choices')"
            class="text-right tabular-nums max-sm:hidden! @max-5xl:hidden"
            :class="row.records ? 'text-foreground' : 'text-muted/60'"
          >
            {{ row.records ? format.count(row.records) : '–' }}
          </TableCell>
        </TableRow>
      </TableBody>
    </Table>
  </div>
</template>
