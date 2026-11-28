<script setup lang="ts">
import PageActions from '~/components/app/PageActions.vue'
import ClientDialog from '~/components/clients/ClientDialog.vue'
import InviteClientDialog from '~/components/clients/InviteClientDialog.vue'
import Icon from '~/components/Icon.vue'
import { Button } from '~/components/ui/button'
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
import { SimpleTooltip } from '~/components/ui/tooltip'
import { useAuth } from '~/composables/useAuth'
import { useConfirm } from '~/composables/useConfirm'
import { usePageMeta } from '~/composables/usePageMeta'
import { hasAbilityRequirement } from '~/lib/access-control'
import { useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * The agency's clients: what each client's people may do with its
 * projects, and who of them can sign in.
 */
const { t } = useI18n()
const auth = useAuth()
const { confirm } = useConfirm()

usePageMeta(() => ({ title: t('clients.title'), description: t('clients.description') }))

const clients = useReactiveQuery('clients.list', undefined, { list: true })
const items = computed(() => clients.data.value ?? [])
const manages = computed(() => hasAbilityRequirement(auth.me.value, 'clients.manage'))

const editing = ref<App.Data.ClientData | null>(null)
const dialogOpen = ref(false)
const inviting = ref<App.Data.ClientData | null>(null)
const inviteOpen = ref(false)

const remove = useReactiveMutation('clients.delete')

const edit = (client: App.Data.ClientData | null) => {
  editing.value = client
  dialogOpen.value = true
}

const invite = (client: App.Data.ClientData) => {
  inviting.value = client
  inviteOpen.value = true
}

const destroy = async (client: App.Data.ClientData) => {
  const confirmed = await confirm({
    title: t('clients.deleteTitle'),
    message: t('clients.deleteConfirm', { client: client.name }),
    confirmLabel: t('actions.remove'),
    variant: 'destructive',
  })

  if (confirmed) remove.mutate({ id: client.id })
}
</script>

<template>
  <div class="grid gap-5">
    <PageActions v-if="manages">
      <Button
        variant="accent"
        @click="edit(null)"
      >
        <Icon name="lucide:plus" />
        {{ t('clients.create') }}
      </Button>
    </PageActions>

    <Table :label="t('clients.title')">
      <TableHeader>
        <TableRow>
          <TableHead>{{ t('clients.fields.name') }}</TableHead>
          <TableHead>{{ t('clients.fields.rights') }}</TableHead>
          <TableHead>{{ t('clients.fields.people') }}</TableHead>
          <TableHead class="text-right">{{ t('clients.fields.projects') }}</TableHead>
          <TableHead
            v-if="manages"
            class="w-0"
          >
            <span class="sr-only">{{ t('actions.moreOptions') }}</span>
          </TableHead>
        </TableRow>
      </TableHeader>
      <TableBody>
        <TableLoadingRow
          v-if="clients.isPending.value"
          :colspan="5"
          :rows="3"
        />
        <TableEmptyRow
          v-else-if="items.length === 0"
          :colspan="5"
          :label="t('clients.empty')"
        />
        <TableRow
          v-for="client in items"
          :key="client.id"
        >
          <TableCell class="font-medium text-primary">{{ client.name }}</TableCell>
          <TableCell :label="t('clients.fields.rights')">
            {{ t(`clients.rights.${client.rights}`) }}
          </TableCell>
          <TableCell
            :label="t('clients.fields.people')"
            class="text-muted"
          >
            <span v-if="client.people.length === 0">–</span>
            <span v-else>{{ client.people.map((person) => person.name).join(', ') }}</span>
          </TableCell>
          <TableCell
            :label="t('clients.fields.projects')"
            class="text-right tabular-nums"
          >
            {{ client.projects }}
          </TableCell>
          <TableCell
            v-if="manages"
            data-label="actions"
          >
            <div class="flex justify-end gap-1">
              <SimpleTooltip :tooltip="t('clients.invite')">
                <Button
                  variant="ghost"
                  size="icon"
                  :aria-label="t('clients.invite')"
                  @click="invite(client)"
                >
                  <Icon name="lucide:user-plus" />
                </Button>
              </SimpleTooltip>
              <SimpleTooltip :tooltip="t('clients.editTitle')">
                <Button
                  variant="ghost"
                  size="icon"
                  :aria-label="t('clients.editTitle')"
                  @click="edit(client)"
                >
                  <Icon name="lucide:pencil" />
                </Button>
              </SimpleTooltip>
              <SimpleTooltip :tooltip="t('actions.remove')">
                <Button
                  variant="ghost"
                  size="icon"
                  class="text-destructive-foreground"
                  :aria-label="t('actions.remove')"
                  :disabled="client.projects > 0"
                  @click="destroy(client)"
                >
                  <Icon name="lucide:trash-2" />
                </Button>
              </SimpleTooltip>
            </div>
          </TableCell>
        </TableRow>
      </TableBody>
    </Table>

    <ClientDialog
      v-model:open="dialogOpen"
      :client="editing"
    />
    <InviteClientDialog
      v-model:open="inviteOpen"
      :client="inviting"
    />
  </div>
</template>
