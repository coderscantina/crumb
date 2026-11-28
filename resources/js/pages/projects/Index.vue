<script setup lang="ts">
import PageActions from '~/components/app/PageActions.vue'
import Icon from '~/components/Icon.vue'
import PublishState from '~/components/projects/PublishState.vue'
import { Button } from '~/components/ui/button'
import { EmptyState } from '~/components/ui/empty-state'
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
import { usePageMeta } from '~/composables/usePageMeta'
import { useScope } from '~/composables/useScope'
import { useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * Every banner the agency runs, one client's when the scope selector picked
 * one (`?client=`), or a client's own when one of its people signs in. A row
 * opens the project.
 */
const { t } = useI18n()
const auth = useAuth()
const scope = useScope()

/** A client's person: the list is their client's and names no client column. */
const client = computed(() => auth.me.value?.client ?? null)
/** The client the list is narrowed to, by the person's membership or by the URL. */
const clientId = computed(() => client.value?.id ?? scope.filteredClientId.value)
const narrowed = computed(() => (client.value ? null : scope.client.value))

usePageMeta(() => ({
  title: t('projects.title'),
  description: narrowed.value
    ? t('projects.ofClient', { client: narrowed.value.name })
    : t('projects.description'),
}))

const projects = useReactiveQuery('projects.list', () => ({ clientId: clientId.value }), {
  list: true,
})
const items = computed(() => projects.data.value ?? [])
</script>

<template>
  <div class="grid gap-5">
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

    <Table
      v-else
      :label="t('projects.title')"
    >
      <TableHeader>
        <TableRow>
          <TableHead>{{ t('projects.fields.name') }}</TableHead>
          <TableHead v-if="!clientId">{{ t('projects.fields.client') }}</TableHead>
          <TableHead>{{ t('projects.fields.domains') }}</TableHead>
          <TableHead>{{ t('projects.fields.state') }}</TableHead>
        </TableRow>
      </TableHeader>
      <TableBody>
        <TableLoadingRow
          v-if="projects.isPending.value"
          :colspan="4"
          :rows="3"
        />
        <TableEmptyRow
          v-else-if="items.length === 0"
          :colspan="4"
          :label="
            narrowed ? t('projects.emptyClient', { client: narrowed.name }) : t('projects.empty')
          "
        />
        <TableRow
          v-for="project in items"
          :key="project.id"
          class="cursor-pointer hover:bg-fill/60"
          @click="$router.push({ name: 'project', params: { id: project.id } })"
        >
          <TableCell>
            <RouterLink
              :to="{ name: 'project', params: { id: project.id } }"
              class="font-medium text-primary hover:underline"
              @click.stop
            >
              {{ project.name }}
            </RouterLink>
          </TableCell>
          <TableCell
            v-if="!clientId"
            :label="t('projects.fields.client')"
          >
            {{ project.clientName }}
          </TableCell>
          <TableCell
            :label="t('projects.fields.domains')"
            class="text-muted"
          >
            {{ project.domains.join(', ') || '–' }}
          </TableCell>
          <TableCell :label="t('projects.fields.state')">
            <PublishState
              :live-version="project.liveVersion"
              :awaiting-approval="project.awaitingApproval"
            />
          </TableCell>
        </TableRow>
      </TableBody>
    </Table>
  </div>
</template>
