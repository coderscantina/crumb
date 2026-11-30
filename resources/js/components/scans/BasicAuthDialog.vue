<script setup lang="ts">
import { ValidationError } from '@kit/reactive-vue'

import FormField from '~/components/FormField.vue'
import { Button } from '~/components/ui/button'
import { Dialog, DialogContent, DialogHeaderCombined } from '~/components/ui/dialog'
import { useReactiveMutation } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * The basic auth credentials a test environment's staging site asks for
 * (0026). The password is never shown again: saving sets both, removing
 * clears both.
 */
const props = defineProps<{ project: App.Data.ProjectData; overview: App.Data.ScanOverviewData }>()
const open = defineModel<boolean>('open', { default: false })

const { t } = useI18n()
const username = ref('')
const password = ref('')

watch(open, (value) => {
  if (!value) return
  username.value = props.overview.basicAuthUsername ?? ''
  password.value = ''
})

const update = useReactiveMutation('scans.updateBasicAuth', {
  onSuccess: () => {
    open.value = false
  },
})

const fieldError = (field: string): string | undefined => {
  const error = update.error.value
  return error instanceof ValidationError ? error.first(field) : undefined
}

const save = () =>
  update.mutate({ projectId: props.project.id, username: username.value, password: password.value })
const remove = () => update.mutate({ projectId: props.project.id, username: null, password: null })
</script>

<template>
  <Dialog v-model:open="open">
    <DialogContent class="max-w-lg">
      <DialogHeaderCombined
        :title="t('scans.basicAuth.title')"
        :description="t('scans.basicAuth.description')"
      />
      <form
        class="grid gap-4"
        data-basic-auth-form
        @submit.prevent="save"
      >
        <FormField
          id="basic-auth-username"
          v-model="username"
          :label="t('scans.basicAuth.username')"
          :error="fieldError('username') ?? fieldError('projectId')"
          autocomplete="off"
          required
        />
        <FormField
          id="basic-auth-password"
          v-model="password"
          type="password"
          :label="t('scans.basicAuth.password')"
          :error="fieldError('password')"
          autocomplete="new-password"
          required
        />
        <div class="flex flex-wrap justify-end gap-2">
          <Button
            v-if="overview.basicAuthUsername"
            type="button"
            variant="destructive"
            class="mr-auto"
            :disabled="update.isPending.value"
            @click="remove"
          >
            {{ t('scans.basicAuth.remove') }}
          </Button>
          <Button
            type="button"
            variant="ghost"
            @click="open = false"
          >
            {{ t('actions.cancel') }}
          </Button>
          <Button
            variant="primary"
            type="submit"
            :loading="update.isPending.value"
          >
            {{ t('actions.save') }}
          </Button>
        </div>
      </form>
    </DialogContent>
  </Dialog>
</template>
