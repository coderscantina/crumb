<script setup lang="ts">
import { useQuery } from '@tanstack/vue-query'

import { api } from '~/api'
import AuthPanel from '~/components/app/AuthPanel.vue'
import { Alert } from '~/components/ui/alert'
import { Button } from '~/components/ui/button'
import { Checkbox } from '~/components/ui/checkbox'
import { Label } from '~/components/ui/label'
import { useAuth } from '~/composables/useAuth'
import { useFormErrors } from '~/composables/useFormErrors'
import { usePageMeta } from '~/composables/usePageMeta'
import { queryKeys } from '~/lib/query-keys'
import { useI18n } from '~/plugins/i18n'

const { t } = useI18n()
const router = useRouter()
const auth = useAuth()
const errors = useFormErrors()

const dpa = useQuery({ queryKey: queryKeys.dpa(), queryFn: () => api.hosted.dpa(), retry: false })

const agreed = ref(false)
const loading = ref(false)

const paragraphs = computed(() =>
  (dpa.data.value?.text ?? '')
    .split(/\n\s*\n/)
    .map((paragraph) => paragraph.trim())
    .filter((paragraph) => paragraph !== '')
)

usePageMeta(() => ({ title: t('hosted.dpa.title') }))

const signOut = async () => {
  await auth.logout()
  await router.push({ name: 'login' })
}

const accept = async () => {
  if (loading.value || !agreed.value || !dpa.data.value) return

  loading.value = true
  errors.clear()
  try {
    await api.hosted.acceptDpa(dpa.data.value.version)
    await auth.refresh()
    await router.push({ name: 'dashboard' })
  } catch (error) {
    errors.capture(error)
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <AuthPanel
    :title="t('hosted.dpa.title')"
    :description="
      dpa.data.value ? t('hosted.dpa.description', { team: dpa.data.value.team }) : undefined
    "
  >
    <p
      v-if="dpa.isPending.value"
      class="text-sm text-muted"
    >
      {{ t('app.loading') }}
    </p>
    <Alert
      v-else-if="dpa.isError.value"
      color="destructive"
      icon="lucide:circle-alert"
    >
      {{ t('hosted.dpa.unavailable') }}
    </Alert>
    <form
      v-else-if="dpa.data.value"
      class="grid gap-5"
      @submit.prevent="accept"
    >
      <article
        class="grid max-h-[50svh] gap-3 overflow-y-auto rounded-panel border border-border bg-card p-5 text-base text-foreground focus-visible:ring-1 focus-visible:ring-ring focus-visible:outline-none"
        tabindex="0"
        :aria-label="t('hosted.dpa.textLabel', { version: dpa.data.value.version })"
      >
        <p
          v-for="(paragraph, index) in paragraphs"
          :key="index"
          :class="index === 0 ? 'font-semibold text-destructive' : undefined"
        >
          {{ paragraph }}
        </p>
      </article>
      <p class="text-xs text-muted">
        {{ t('hosted.dpa.version', { version: dpa.data.value.version }) }}
      </p>

      <Alert
        v-if="!dpa.data.value.canAccept"
        icon="lucide:info"
      >
        {{ t('hosted.dpa.ownerOnly', { team: dpa.data.value.team }) }}
      </Alert>
      <template v-else>
        <div class="flex items-start gap-2">
          <Checkbox
            id="agree"
            v-model="agreed"
            class="mt-0.5"
          />
          <Label
            for="agree"
            class="cursor-pointer leading-snug"
          >
            {{ t('hosted.dpa.agree', { team: dpa.data.value.team }) }}
          </Label>
        </div>

        <Alert
          v-if="errors.message.value"
          color="destructive"
          icon="lucide:circle-alert"
        >
          {{ errors.message.value }}
        </Alert>

        <Button
          variant="primary"
          type="submit"
          class="w-full sm:w-auto sm:justify-self-start"
          :disabled="!agreed"
          :loading="loading"
        >
          {{ t('hosted.dpa.submit') }}
        </Button>
      </template>
    </form>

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
