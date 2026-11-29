<script setup lang="ts">
import { Button } from '~/components/ui/button'
import { EmptyState } from '~/components/ui/empty-state'
import { useI18n } from '~/plugins/i18n'

/** A section whose data did not load: what failed, and a way to try again. */
defineProps<{ title: string }>()
defineEmits<{ retry: [] }>()

const { t } = useI18n()
</script>

<template>
  <EmptyState
    icon="lucide:triangle-alert"
    tone="error"
    :title="title"
    :description="t('projects.loadError.description')"
  >
    <Button
      variant="default"
      @click="$emit('retry')"
    >
      {{ t('errorBoundary.retry') }}
    </Button>
  </EmptyState>
</template>
