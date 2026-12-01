<script setup lang="ts">
import { Button } from '~/components/ui/button'
import { EmptyState } from '~/components/ui/empty-state'
import { useI18n } from '~/plugins/i18n'

const { t } = useI18n()
const route = useRoute()

const error = ref<Error | null>(null)

/**
 * Catches render, watcher and lifecycle failures below this component. An
 * error in an async event handler never reaches here — that is what the API
 * client's error toasts are for. Returning false stops the error from
 * travelling further up, where the app's only remaining option is a blank
 * screen.
 */
onErrorCaptured((caught) => {
  error.value = caught instanceof Error ? caught : new Error(String(caught))
  console.error('[error-boundary]', caught)

  return false
})

// Navigating away is a retry: the failing subtree is gone either way.
watch(
  () => route.fullPath,
  () => (error.value = null)
)

// `v-else` unmounts the failed subtree, so retrying mounts a fresh one rather
// than resuming a half-torn-down instance.
const retry = () => (error.value = null)

const reload = () => window.location.reload()

// The stack is noise for a user; in dev it is the whole point.
const isDev = import.meta.env.DEV
</script>

<template>
  <!-- The same shape as "not found" and "access is restricted": one mark, what
       happened, and the ways out. -->
  <EmptyState
    v-if="error"
    icon="lucide:triangle-alert"
    tone="error"
    :title="t('errorBoundary.title')"
    :description="t('errorBoundary.description')"
    class="mx-auto max-w-xl"
  >
    <pre
      v-if="isDev"
      class="w-full overflow-x-auto rounded-md bg-fill p-3 text-left text-xs whitespace-pre-wrap text-muted"
      >{{ error.message }}</pre>
    <Button
      variant="primary"
      @click="retry"
    >
      {{ t('errorBoundary.retry') }}
    </Button>
    <Button @click="reload">
      {{ t('errorBoundary.reload') }}
    </Button>
  </EmptyState>
  <slot v-else />
</template>
