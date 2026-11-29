<script setup lang="ts">
import PageActions from '~/components/app/PageActions.vue'
import Icon from '~/components/Icon.vue'
import CreateProjectDialog from '~/components/projects/CreateProjectDialog.vue'
import PublishState from '~/components/projects/PublishState.vue'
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
import { useAuth } from '~/composables/useAuth'
import { usePageMeta } from '~/composables/usePageMeta'
import { hasAbilityRequirement } from '~/lib/access-control'
import { useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * Every banner the agency runs, one client's with `?client=`, or a client's
 * own when one of its people signs in. A row opens the project.
 */
const { t } = useI18n()
const auth = useAuth()
const route = useRoute()

usePageMeta(() => ({ title: t('projects.title'), description: t('projects.description') }))

const client = computed(() => auth.me.value?.client ?? null)
const clientId = computed(
  () => client.value?.id ?? (typeof route.query.client === 'string' ? route.query.client : null)
)
const projects = useReactiveQuery('projects.list', () => ({ clientId: clientId.value }), {
  list: true,
})
const items = computed(() => projects.data.value ?? [])
const creates = computed(
  () => client.value === null && hasAbilityRequirement(auth.me.value, 'projects.manage')
)
const creating = ref(false)
</script>

<template>
  <div class="grid gap-5">
    <PageActions v-if="creates">
      <Button
        variant="accent"
        @click="creating = true"
      >
        <Icon name="lucide:plus" />
        {{ t('projects.create') }}
      </Button>
    </PageActions>

    <Table :label="t('projects.title')">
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
          :label="t('projects.empty')"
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

    <CreateProjectDialog
      v-if="creates"
      v-model:open="creating"
    />
  </div>
</template>
