<script setup lang="ts">
import { toast } from 'vue-sonner'

import { api } from '~/api'
import AuthPanel from '~/components/app/AuthPanel.vue'
import { Alert } from '~/components/ui/alert'
import { Button } from '~/components/ui/button'
import { useAuth } from '~/composables/useAuth'
import { useConfirm } from '~/composables/useConfirm'
import { useFormErrors } from '~/composables/useFormErrors'
import { usePageMeta } from '~/composables/usePageMeta'
import { useI18n } from '~/plugins/i18n'

/**
 * New code was uploaded over a zip install and the database is still on the
 * old version (decision 0014). The router keeps everyone here until an
 * owner confirms; the update runs kit:setup on the server.
 */
const { t } = useI18n()
const router = useRouter()
const auth = useAuth()
const { confirm } = useConfirm()
const errors = useFormErrors()

const upgrade = computed(() => auth.me.value?.upgrade ?? null)
const running = ref(false)

usePageMeta(() => ({ title: t('upgrade.title') }))

const signOut = async () => {
  await auth.logout()
  await router.push({ name: 'login' })
}

const run = async () => {
  const pending = upgrade.value
  if (!pending || running.value) return

  const confirmed = await confirm({
    title: t('upgrade.confirmTitle'),
    message: t('upgrade.confirmMessage', { to: pending.to }),
    confirmLabel: t('upgrade.run'),
  })
  if (!confirmed) return

  running.value = true
  errors.clear()
  try {
    await api.upgrade.run()
    await auth.refresh()
    toast.success(t('upgrade.done', { to: pending.to }))
    await router.push({ name: 'dashboard' })
  } catch (error) {
    errors.capture(error)
  } finally {
    running.value = false
  }
}
</script>

<template>
  <AuthPanel
    :title="t('upgrade.title')"
    :description="
      upgrade ? t('upgrade.description', { from: upgrade.from, to: upgrade.to }) : undefined
    "
  >
    <template v-if="upgrade?.canRun">
      <p class="text-sm text-foreground">{{ t('upgrade.explain') }}</p>
      <Alert
        v-if="errors.message.value"
        color="destructive"
        icon="lucide:circle-alert"
      >
        {{ errors.message.value }}
      </Alert>
      <Button
        variant="primary"
        class="w-full"
        :loading="running"
        @click="run"
      >
        {{ t('upgrade.run') }}
      </Button>
    </template>
    <Alert
      v-else-if="upgrade"
      icon="lucide:info"
    >
      {{ t('upgrade.ownerOnly') }}
    </Alert>
    <p
      v-else
      class="text-sm text-muted"
    >
      {{ t('upgrade.nothing') }}
    </p>

    <template #footer>
      <button
        type="button"
        class="cursor-pointer text-sm text-muted hover:text-primary hover:underline"
        @click="signOut"
      >
        {{ t('auth.logout') }}
      </button>
    </template>
  </AuthPanel>
</template>
