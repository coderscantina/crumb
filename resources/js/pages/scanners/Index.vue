<script setup lang="ts">
import PageActions from '~/components/app/PageActions.vue'
import Icon from '~/components/Icon.vue'
import ScannerDialog from '~/components/scanners/ScannerDialog.vue'
import { Button } from '~/components/ui/button'
import { EmptyState } from '~/components/ui/empty-state'
import { Skeleton } from '~/components/ui/skeleton'
import { SimpleTooltip } from '~/components/ui/tooltip'
import { useConfirm } from '~/composables/useConfirm'
import { useFormat } from '~/composables/useFormat'
import { usePageMeta } from '~/composables/usePageMeta'
import { useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * The scanner workers allowed to pull this install's scans, what
 * `scanner:install` and `scanner:revoke` do on a shell, for a shared host
 * that has none (docs/scanning.md). Root only: a worker serves every team.
 */
const { t } = useI18n()
const { relative } = useFormat()
const { confirm } = useConfirm()

usePageMeta(() => ({ title: t('scanners.title'), description: t('scanners.description') }))

const installations = useReactiveQuery('scannerInstallations.list')
const revoke = useReactiveMutation('scannerInstallations.revoke')

const connecting = ref(false)

const confirmRevoke = async (installation: App.Data.ScannerInstallationData) => {
  const confirmed = await confirm({
    title: t('scanners.revokeTitle'),
    message: t('scanners.revokeConfirm', { name: installation.name }),
    confirmLabel: t('actions.revoke'),
    variant: 'destructive',
  })

  if (confirmed) revoke.mutate({ id: installation.id })
}
</script>

<template>
  <div class="grid gap-5">
    <PageActions>
      <Button
        variant="accent"
        @click="connecting = true"
      >
        <Icon name="lucide:plus" />
        {{ t('scanners.create') }}
      </Button>
    </PageActions>

    <div
      v-if="installations.isPending.value"
      class="grid gap-2"
    >
      <Skeleton class="h-16 rounded-panel" />
    </div>

    <EmptyState
      v-else-if="(installations.data.value ?? []).length === 0"
      icon="lucide:scan-search"
      :title="t('scanners.empty')"
      :description="t('scanners.emptyHint')"
    >
      <Button
        variant="accent"
        @click="connecting = true"
      >
        <Icon name="lucide:plus" />
        {{ t('scanners.create') }}
      </Button>
    </EmptyState>

    <ul
      v-else
      class="divide-y divide-border overflow-hidden rounded-panel border border-panel-border bg-panel"
    >
      <li
        v-for="installation in installations.data.value ?? []"
        :key="installation.id"
        class="flex items-center justify-between gap-3 px-4 py-3"
      >
        <div class="grid min-w-0 gap-0.5">
          <span class="truncate text-sm font-medium text-primary">{{ installation.name }}</span>
          <span class="text-xs text-muted">
            {{
              installation.lastSeenAt
                ? t('scanners.lastSeen', { when: relative(installation.lastSeenAt) })
                : t('scanners.neverSeen')
            }}
            · {{ t('scanners.created', { when: relative(installation.createdAt) }) }}
          </span>
        </div>
        <SimpleTooltip
          :tooltip="t('actions.revoke')"
          as-child
        >
          <Button
            variant="ghost"
            size="icon"
            class="shrink-0 text-destructive-foreground"
            :aria-label="t('scanners.revokeNamed', { name: installation.name })"
            @click="confirmRevoke(installation)"
          >
            <Icon name="lucide:trash-2" />
          </Button>
        </SimpleTooltip>
      </li>
    </ul>

    <ScannerDialog v-model:open="connecting" />
  </div>
</template>
