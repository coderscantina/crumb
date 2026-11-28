<script setup lang="ts">
import { ValidationError } from '@kit/reactive-vue'

import FormField from '~/components/FormField.vue'
import { Alert } from '~/components/ui/alert'
import { Button } from '~/components/ui/button'
import { Dialog, DialogContent, DialogHeaderCombined } from '~/components/ui/dialog'
import { InputField } from '~/components/ui/form'
import { useReactiveMutation } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * Connects a scanner worker. The answer carries the three values the worker
 * runs with, and the token and secret are never shown again, so the dialog
 * stays on them until the person closes it.
 */
const open = defineModel<boolean>('open', { default: false })

const { t } = useI18n()

const name = ref('')
const issued = ref<App.Data.ScannerSecretData | null>(null)

watch(open, (value) => {
  if (!value) return
  name.value = ''
  issued.value = null
})

const create = useReactiveMutation('scannerInstallations.create', {
  onSuccess: (result) => {
    issued.value = result
  },
})

const nameError = computed(() =>
  create.error.value instanceof ValidationError ? create.error.value.first('name') : undefined
)

const values = computed(() =>
  issued.value
    ? [
        { key: 'CRUMB_URL', value: issued.value.url },
        { key: 'CRUMB_SCANNER_TOKEN', value: issued.value.token },
        { key: 'CRUMB_SCANNER_SECRET', value: issued.value.secret },
      ]
    : []
)
</script>

<template>
  <Dialog v-model:open="open">
    <DialogContent
      class="max-w-xl"
      @interact-outside="(event) => issued && event.preventDefault()"
    >
      <template v-if="issued">
        <DialogHeaderCombined
          :title="t('scanners.issuedTitle', { name: issued.installation.name })"
          :description="t('scanners.issuedDescription')"
        />
        <div class="grid gap-4">
          <InputField
            v-for="entry in values"
            :id="`scanner-${entry.key}`"
            :key="entry.key"
            :name="`scanner-${entry.key}`"
            :label="entry.key"
            :model-value="entry.value"
            :actions="['copy']"
            input-class="font-mono"
            readonly
          />
          <Alert
            color="info"
            icon="lucide:info"
          >
            {{ t('scanners.issuedHint') }}
          </Alert>
        </div>
        <div class="flex justify-end">
          <Button
            variant="primary"
            @click="open = false"
          >
            {{ t('account.actions.done') }}
          </Button>
        </div>
      </template>

      <template v-else>
        <DialogHeaderCombined
          :title="t('scanners.create')"
          :description="t('scanners.formDescription')"
        />
        <form
          class="grid gap-4"
          @submit.prevent="create.mutate({ name })"
        >
          <FormField
            id="scanner-name"
            v-model="name"
            :label="t('scanners.name')"
            :description="t('scanners.nameHint')"
            :error="nameError"
            required
            autofocus
          />
          <div class="flex justify-end gap-2">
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
              :loading="create.isPending.value"
              :disabled="!name"
            >
              {{ t('scanners.connect') }}
            </Button>
          </div>
        </form>
      </template>
    </DialogContent>
  </Dialog>
</template>
