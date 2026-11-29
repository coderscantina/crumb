<script setup lang="ts">
import PageActions from '~/components/app/PageActions.vue'
import Icon from '~/components/Icon.vue'
import StatPanel from '~/components/stats/StatPanel.vue'
import SuspendTcfDialog from '~/components/tcf/SuspendTcfDialog.vue'
import { Button } from '~/components/ui/button'
import { EmptyState } from '~/components/ui/empty-state'
import { Skeleton } from '~/components/ui/skeleton'
import { useConfirm } from '~/composables/useConfirm'
import { useFormat } from '~/composables/useFormat'
import { usePageMeta } from '~/composables/usePageMeta'
import { useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * The operator's switch for a publisher who misuses the CMP (TCF Policy,
 * G3): suspend TCF for a project or a team, and the record of who did it,
 * when and why, also after lifting. What `tcf:suspend` does on a shell.
 * Root only: it acts across every team of the install.
 */
const { t } = useI18n()
const { date, dateTime } = useFormat()
const { confirm } = useConfirm()

usePageMeta(() => ({
  title: t('tcfSuspensions.title'),
  description: t('tcfSuspensions.description'),
}))

const suspensions = useReactiveQuery('tcfSuspensions.list')
const lift = useReactiveMutation('tcfSuspensions.lift')

const suspending = ref(false)

const groups = computed(() => {
  const rows = suspensions.data.value ?? []
  return [
    { key: 'active', rows: rows.filter((row) => row.liftedAt === null) },
    { key: 'lifted', rows: rows.filter((row) => row.liftedAt !== null) },
  ].filter((group) => group.rows.length > 0)
})

const target = (row: App.Data.TcfSuspensionData) =>
  row.projectName ?? t('tcfSuspensions.wholeTeam', { team: row.teamName })

const confirmLift = async (row: App.Data.TcfSuspensionData) => {
  const confirmed = await confirm({
    title: t('tcfSuspensions.liftTitle'),
    message: t('tcfSuspensions.liftConfirm', { target: target(row) }),
    confirmLabel: t('tcfSuspensions.lift'),
  })
  if (confirmed) lift.mutate({ id: row.id })
}
</script>

<template>
  <div class="grid gap-3">
    <PageActions>
      <Button
        variant="primary"
        @click="suspending = true"
      >
        <Icon name="lucide:shield-off" />
        {{ t('tcfSuspensions.create') }}
      </Button>
    </PageActions>

    <Skeleton
      v-if="suspensions.isPending.value"
      class="h-32 rounded-panel"
    />

    <EmptyState
      v-else-if="groups.length === 0"
      icon="lucide:shield-check"
      :title="t('tcfSuspensions.empty')"
      :description="t('tcfSuspensions.emptyHint')"
    />

    <template v-else>
      <StatPanel
        v-for="group in groups"
        :key="group.key"
        :title="t(`tcfSuspensions.groups.${group.key}`)"
        :meta="String(group.rows.length)"
        :data-suspensions="group.key"
      >
        <ul class="-mx-4.5 -mb-4.5 divide-y divide-border/60 border-t border-border">
          <li
            v-for="row in group.rows"
            :key="row.id"
            class="flex items-start justify-between gap-x-4 gap-y-2 px-4.5 py-3 max-sm:flex-col"
            :data-suspension="row.id"
          >
            <div class="grid min-w-0 gap-1">
              <p class="flex items-center gap-2 font-medium text-primary">
                <Icon
                  v-if="row.liftedAt === null"
                  name="lucide:octagon-x"
                  class="shrink-0 text-destructive"
                  aria-hidden="true"
                />
                <span class="truncate">{{ target(row) }}</span>
              </p>
              <p class="text-sm text-muted">
                <template v-if="row.projectName">{{ row.teamName }} · </template>
                <span :title="dateTime(row.suspendedAt)">{{
                  t('tcfSuspensions.suspendedBy', {
                    date: date(row.suspendedAt),
                    name: row.suspendedBy ?? t('tcfSuspensions.someone'),
                  })
                }}</span>
                <template v-if="row.liftedAt">
                  ·
                  <span :title="dateTime(row.liftedAt)">{{
                    t('tcfSuspensions.liftedOn', { date: date(row.liftedAt) })
                  }}</span>
                </template>
              </p>
              <p class="text-sm text-pretty whitespace-pre-line text-primary select-text">
                {{ row.reason }}
              </p>
            </div>
            <Button
              v-if="row.liftedAt === null"
              variant="default"
              size="sm"
              class="shrink-0"
              :aria-label="`${t('tcfSuspensions.lift')}: ${target(row)}`"
              @click="confirmLift(row)"
            >
              {{ t('tcfSuspensions.lift') }}
            </Button>
          </li>
        </ul>
      </StatPanel>
    </template>

    <SuspendTcfDialog v-model:open="suspending" />
  </div>
</template>
