<script setup lang="ts">
import { Badge } from '~/components/ui/badge'
import { useI18n } from '~/plugins/i18n'

/** Where a project's banner stands: live at a version, waiting for the client, or never published. */
defineProps<{ liveVersion: number | null; awaitingApproval: boolean }>()

const { t } = useI18n()
</script>

<template>
  <span class="inline-flex flex-wrap items-center gap-1.5">
    <Badge
      v-if="awaitingApproval"
      variant="warning"
      size="sm"
    >
      {{ t('projects.state.awaiting') }}
    </Badge>
    <span
      v-if="liveVersion !== null"
      class="text-sm text-primary tabular-nums"
    >
      {{ t('projects.state.live', { version: liveVersion }) }}
    </span>
    <span
      v-else-if="!awaitingApproval"
      class="text-sm text-muted"
    >
      {{ t('projects.state.draft') }}
    </span>
  </span>
</template>
