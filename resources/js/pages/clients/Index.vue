<script setup lang="ts">
import PageActions from '~/components/app/PageActions.vue'
import ClientSheet from '~/components/clients/ClientSheet.vue'
import Icon from '~/components/Icon.vue'
import { AvatarList } from '~/components/ui/avatar'
import { Button } from '~/components/ui/button'
import { TableFilter, TableToolbar } from '~/components/ui/data-table'
import { EmptyState } from '~/components/ui/empty-state'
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
import { usePageMeta } from '~/composables/usePageMeta'
import { useScope } from '~/composables/useScope'
import { useTableQueryState } from '~/composables/useTableQueryState'
import { useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * The agency's clients: what each client's people may do with its projects,
 * who of them can sign in and how many projects it has. A row opens the
 * client, where its people are invited and removed. Search and sort are in
 * the URL, and so is the open client (`?open=`), so both can be linked.
 */
const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const scope = useScope()

usePageMeta(() => ({ title: t('clients.title'), description: t('clients.description') }))

const table = useTableQueryState({
  defaultSort: { column: 'name', direction: 'asc' },
  searchDebounce: 150,
})

const clients = useReactiveQuery('clients.list', undefined, { list: true })
const all = computed(() => clients.data.value ?? [])

const rows = computed(() => {
  const needle = String(table.params.value.q ?? '')
    .trim()
    .toLocaleLowerCase()
  const matches = (value: string) => value.toLocaleLowerCase().includes(needle)
  const sign = table.sort.value.direction === 'desc' ? -1 : 1
  const byName = (a: App.Data.ClientData, b: App.Data.ClientData) =>
    a.name.localeCompare(b.name, undefined, { sensitivity: 'base' })

  return all.value
    .filter(
      (client) =>
        needle === '' ||
        matches(client.name) ||
        client.people.some((person) => matches(person.name) || matches(person.email)) ||
        client.invites.some((invite) => matches(invite.email))
    )
    .toSorted((a, b) =>
      table.sort.value.column === 'projects'
        ? (a.projects - b.projects) * sign || byName(a, b)
        : byName(a, b) * sign
    )
})

const openId = computed(() => (typeof route.query.open === 'string' ? route.query.open : null))
const opened = computed(() => all.value.find((client) => client.id === openId.value) ?? null)

const show = (id: string | null) => {
  const { open: _open, ...query } = route.query
  void router.push({ query: id ? { ...query, open: id } : query })
}

const sheetOpen = computed({
  get: () => opened.value !== null,
  set: (value) => {
    if (!value) show(null)
  },
})

const people = (client: App.Data.ClientData) =>
  client.people.map((person) => ({ id: person.id, name: person.name }))
</script>

<template>
  <div class="grid gap-4">
    <PageActions v-if="scope.canCreateClient.value">
      <Button
        variant="accent"
        @click="scope.creating.value = 'client'"
      >
        <Icon name="lucide:plus" />
        {{ t('clients.create') }}
      </Button>
    </PageActions>

    <EmptyState
      v-if="clients.isError.value && !clients.data.value"
      icon="lucide:triangle-alert"
      tone="error"
      :title="t('clients.listError')"
    >
      <Button
        variant="accent"
        @click="clients.refetch()"
      >
        {{ t('errorBoundary.retry') }}
      </Button>
    </EmptyState>

    <EmptyState
      v-else-if="clients.data.value && all.length === 0"
      icon="lucide:building-2"
      :title="t('clients.empty')"
      :description="t('clients.emptyHint')"
    >
      <Button
        v-if="scope.canCreateClient.value"
        variant="accent"
        @click="scope.creating.value = 'client'"
      >
        <Icon name="lucide:plus" />
        {{ t('clients.create') }}
      </Button>
    </EmptyState>

    <template v-else>
      <TableToolbar>
        <TableFilter
          :model-value="{}"
          v-model:search="table.search.value"
          :fields="[]"
          :placeholder="t('clients.search')"
        />
      </TableToolbar>

      <Table :label="t('clients.title')">
        <TableHeader>
          <TableRow>
            <TableSortableHead
              v-model="table.sort.value"
              column="name"
            >
              {{ t('clients.fields.client') }}
            </TableSortableHead>
            <TableHead>{{ t('clients.fields.rights') }}</TableHead>
            <TableHead>{{ t('clients.fields.people') }}</TableHead>
            <TableSortableHead
              v-model="table.sort.value"
              column="projects"
              align="end"
            >
              {{ t('clients.fields.projects') }}
            </TableSortableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          <TableLoadingRow
            v-if="clients.isPending.value"
            :colspan="4"
            :rows="3"
          />
          <TableEmptyRow
            v-else-if="rows.length === 0"
            :colspan="4"
            :label="t('clients.noMatch')"
          />
          <TableRow
            v-for="client in rows"
            :key="client.id"
            class="cursor-pointer"
            @click="show(client.id)"
          >
            <TableCell>
              <button
                type="button"
                class="cursor-pointer rounded-sm text-left font-medium text-primary hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                :aria-label="t('clients.open', { client: client.name })"
                @click.stop="show(client.id)"
              >
                {{ client.name }}
              </button>
            </TableCell>
            <TableCell
              :label="t('clients.fields.rights')"
              class="text-foreground"
            >
              {{ t(`clients.rights.${client.rights}`) }}
            </TableCell>
            <TableCell :label="t('clients.fields.people')">
              <div class="flex items-center gap-2.5">
                <AvatarList
                  v-if="client.people.length > 0"
                  :users="people(client)"
                  :max="4"
                />
                <span
                  v-if="client.invites.length > 0"
                  class="whitespace-nowrap text-muted"
                >
                  {{ t('clients.invited', { count: client.invites.length }) }}
                </span>
                <span
                  v-else-if="client.people.length === 0"
                  class="text-muted/60"
                >
                  {{ t('clients.nobody') }}
                </span>
              </div>
            </TableCell>
            <TableCell
              :label="t('clients.fields.projects')"
              class="text-right tabular-nums"
              :class="client.projects ? 'text-foreground' : 'text-muted/60'"
            >
              {{ client.projects || '–' }}
              <span
                v-if="client.projects"
                class="text-muted sm:hidden"
              >
                {{ t('clients.projects.unit', { count: client.projects }) }}
              </span>
            </TableCell>
          </TableRow>
        </TableBody>
      </Table>
    </template>

    <ClientSheet
      v-model:open="sheetOpen"
      :client="opened"
    />
  </div>
</template>
