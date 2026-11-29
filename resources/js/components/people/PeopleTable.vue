<script setup lang="ts">
import type { PeopleSegment } from '~/api/resources/people'
import Icon from '~/components/Icon.vue'
import { UserAvatar, type PresenceStatus } from '~/components/ui/avatar'
import { Badge } from '~/components/ui/badge'
import { Button } from '~/components/ui/button'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '~/components/ui/select'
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
import { SimpleTooltip } from '~/components/ui/tooltip'
import { useFormat } from '~/composables/useFormat'
import { useRoleLabels } from '~/composables/useRoleLabels'
import type { TableSort } from '~/composables/useTableQueryState'
import { useI18n } from '~/plugins/i18n'

/**
 * Accounts and outstanding invitations in one table. A row's `kind` decides
 * which actions it has, `state` decides which badge it wears, and the
 * per-row permission flags come from the server, so this component holds no
 * role arithmetic of its own.
 */
const props = defineProps<{
  rows: App.Data.PersonData[]
  /** Who is on the page right now; null renders no indicator. Invitations have no session and never get one. */
  statusOf?: (id: string) => PresenceStatus | null
  roles: App.Data.RoleData[]
  loading: boolean
  refetching: boolean
  /** The client a person or an invitation belongs to, for the client's people. */
  clientOf?: (id: string) => { id: string; name: string } | null
  /** Empty-state copy changes once a filter is on: nothing found is not nothing here. */
  filtered: boolean
  segment: PeopleSegment
}>()

const emit = defineEmits<{
  assignRole: [person: App.Data.PersonData, role: string]
  remove: [person: App.Data.PersonData]
  resend: [person: App.Data.PersonData]
  history: [person: App.Data.PersonData]
}>()

const sort = defineModel<TableSort>('sort', { required: true })

const { t } = useI18n()
const { date, dateTime, relative } = useFormat()

const COLUMNS = 5

/** The row whose role cell is currently a select. One at a time. */
const editingRole = ref<string | null>(null)

const labels = useRoleLabels()

const roleName = (key: string | null): string =>
  labels.name(key, props.roles.find((role) => role.key === key)?.name)

const stateVariant = (state: string) =>
  state === 'active' ? 'success' : state === 'expired' ? 'destructive' : 'warning'

const chooseRole = (person: App.Data.PersonData, role: string) => {
  editingRole.value = null
  if (role !== person.role) emit('assignRole', person, role)
}

const emptyLabel = computed(() => {
  if (props.filtered) return t('users.empty.filtered')

  return props.segment === 'pending' ? t('users.empty.pending') : t('users.empty.all')
})
</script>

<template>
  <!-- A container, so columns follow the table's own width: the sidebar and
       its resizer change that without the window changing. -->
  <div class="@container">
    <Table :label="t('users.title')">
      <TableHeader>
        <TableRow>
          <TableSortableHead
            v-model="sort"
            column="name"
          >
            {{ t('users.person') }}
          </TableSortableHead>
          <TableHead>{{ t('users.role') }}</TableHead>
          <TableHead>{{ t('users.status') }}</TableHead>
          <TableSortableHead
            v-model="sort"
            column="created_at"
            class="sm:@max-3xl:hidden"
          >
            {{ t('users.joined') }}
          </TableSortableHead>
          <TableHead>
            <span class="sr-only">{{ t('users.rowActions') }}</span>
          </TableHead>
        </TableRow>
      </TableHeader>

      <!-- Dim while refetching with rows on screen; skeletons only when there is nothing yet. -->
      <TableBody :class="['transition-opacity', refetching ? 'opacity-50' : '']">
        <TableLoadingRow
          v-if="loading"
          :colspan="COLUMNS"
          :rows="5"
        />
        <TableEmptyRow
          v-else-if="rows.length === 0"
          :colspan="COLUMNS"
          :label="emptyLabel"
        />
        <TableRow
          v-for="person in rows"
          :key="person.id"
        >
          <!-- The subject column takes what the others leave and truncates in it:
             a cell is otherwise as wide as its longest name or address, and a
             long one pushes the last column out of the table. The other
             columns keep to one line, or this one would squeeze them. -->
          <TableCell class="sm:w-full sm:max-w-0">
            <div class="flex items-center gap-3">
              <UserAvatar
                :name="person.name ?? person.email"
                :avatar="person.avatarUrl"
                :status="person.kind === 'user' ? (statusOf?.(person.id) ?? null) : null"
                :class="person.kind === 'invite' ? 'opacity-60 grayscale' : ''"
              />
              <div class="min-w-0">
                <div class="flex min-w-0 items-center gap-1.5 font-medium">
                  <span class="truncate">{{ person.name ?? person.email }}</span>
                  <SimpleTooltip
                    v-if="person.twoFactorEnabled || person.hasPasskey"
                    :tooltip="t(person.twoFactorEnabled ? 'users.twoFactorOn' : 'users.passkeyOn')"
                  >
                    <Icon
                      name="lucide:shield-check"
                      class="text-success-foreground"
                    />
                  </SimpleTooltip>
                </div>
                <div class="truncate text-xs text-muted">
                  {{ person.kind === 'invite' ? t('users.invitedPerson') : person.email }}
                </div>
              </div>
            </div>
          </TableCell>

          <TableCell :label="t('users.role')">
            <Select
              v-if="editingRole === person.id && person.role !== 'client'"
              :model-value="person.role ?? ''"
              @update:model-value="chooseRole(person, String($event))"
            >
              <SelectTrigger class="h-8 w-36">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem
                  v-for="role in roles"
                  :key="role.key"
                  :value="role.key"
                  :title="labels.hint(role.key) ?? undefined"
                >
                  {{ roleName(role.key) }}
                </SelectItem>
              </SelectContent>
            </Select>
            <button
              v-else-if="person.canAssignRole && person.role !== 'client'"
              type="button"
              class="cursor-pointer rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
              :aria-label="t('users.changeRole')"
              @click="editingRole = person.id"
            >
              <Badge
                variant="secondary"
                size="sm"
                :title="labels.hint(person.role) ?? undefined"
                >{{ roleName(person.role) }}</Badge
              >
            </button>
            <span
              v-else
              class="inline-flex flex-wrap items-center gap-x-2 gap-y-1 sm:flex-nowrap sm:whitespace-nowrap"
            >
              <Badge
                variant="surface"
                size="sm"
                :title="labels.hint(person.role) ?? undefined"
                >{{ roleName(person.role) }}</Badge
              >
              <RouterLink
                v-if="clientOf?.(person.id)"
                :to="{ name: 'clients', query: { open: clientOf(person.id)?.id } }"
                class="rounded-sm text-sm text-muted underline decoration-border-strong underline-offset-2 hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
              >
                {{ clientOf(person.id)?.name }}
              </RouterLink>
            </span>
          </TableCell>

          <TableCell :label="t('users.status')">
            <Badge
              :variant="stateVariant(person.state)"
              size="sm"
            >
              {{ t(`users.states.${person.state}`) }}
            </Badge>
          </TableCell>

          <TableCell
            :label="t('users.joined')"
            class="text-muted sm:whitespace-nowrap sm:@max-3xl:hidden"
          >
            <span
              v-if="person.kind === 'invite' && person.state === 'pending'"
              :title="dateTime(person.expiresAt)"
            >
              {{ t('users.expires', { when: relative(person.expiresAt) }) }}
            </span>
            <span
              v-else
              :title="dateTime(person.createdAt)"
            >
              {{ date(person.createdAt) }}
            </span>
          </TableCell>

          <TableCell>
            <div class="flex grow justify-end gap-1">
              <SimpleTooltip
                v-if="person.kind === 'user'"
                :tooltip="t('records.history.title')"
              >
                <Button
                  variant="ghost"
                  size="icon"
                  class="max-sm:size-10"
                  :aria-label="t('records.history.title')"
                  @click="emit('history', person)"
                >
                  <Icon name="lucide:history" />
                </Button>
              </SimpleTooltip>
              <SimpleTooltip
                v-if="person.canResend"
                :tooltip="t('users.invites.resend')"
              >
                <Button
                  variant="ghost"
                  size="icon"
                  class="max-sm:size-10"
                  :aria-label="t('users.invites.resend')"
                  @click="emit('resend', person)"
                >
                  <Icon name="lucide:send" />
                </Button>
              </SimpleTooltip>
              <SimpleTooltip
                v-if="person.canRemove"
                :tooltip="person.kind === 'invite' ? t('actions.revoke') : t('actions.remove')"
              >
                <Button
                  variant="ghost"
                  size="icon"
                  class="text-destructive-foreground max-sm:size-10"
                  :aria-label="person.kind === 'invite' ? t('actions.revoke') : t('actions.remove')"
                  @click="emit('remove', person)"
                >
                  <Icon :name="person.kind === 'invite' ? 'lucide:trash-2' : 'lucide:user-minus'" />
                </Button>
              </SimpleTooltip>
            </div>
          </TableCell>
        </TableRow>
      </TableBody>
    </Table>
  </div>
</template>
