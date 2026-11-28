<script setup lang="ts">
import { type ConflictError, ValidationError } from '@kit/reactive-vue'

import FormField from '~/components/FormField.vue'
import { Button } from '~/components/ui/button'
import { Dialog, DialogContent, DialogHeaderCombined } from '~/components/ui/dialog'
import { RadioGroup, RadioGroupItem } from '~/components/ui/radio-group'
import { useReactiveMutation } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * Adds a client or edits one: its name and what its people may do. A save
 * against a client someone else changed meanwhile takes their version and
 * says so, instead of overwriting it.
 */
const props = defineProps<{ client: App.Data.ClientData | null }>()
const open = defineModel<boolean>('open', { default: false })

const { t } = useI18n()

const rightsOptions: App.Enums.ClientRights[] = ['read-only', 'approve', 'edit']
const name = ref('')
const rights = ref<App.Enums.ClientRights>('read-only')
const version = ref(1)

const fill = (client: App.Data.ClientData | null) => {
  name.value = client?.name ?? ''
  rights.value = client?.rights ?? 'read-only'
  version.value = client?.version ?? 1
}

watch(open, (value) => value && fill(props.client))

const close = () => {
  open.value = false
}

const create = useReactiveMutation('clients.create', { onSuccess: close })
const update = useReactiveMutation('clients.update', {
  onSuccess: close,
  onConflict: (error: ConflictError<App.Data.ClientData>) => fill(error.current),
})

const fieldError = (field: string): string | undefined => {
  const error = create.error.value ?? update.error.value
  return error instanceof ValidationError ? error.first(field) : undefined
}

const save = () => {
  if (props.client) {
    update.mutate({
      id: props.client.id,
      version: version.value,
      name: name.value,
      rights: rights.value,
    })
  } else {
    create.mutate({ name: name.value, rights: rights.value })
  }
}
</script>

<template>
  <Dialog v-model:open="open">
    <DialogContent class="max-w-lg">
      <DialogHeaderCombined :title="client ? t('clients.editTitle') : t('clients.createTitle')" />
      <form
        class="grid gap-5"
        @submit.prevent="save"
      >
        <FormField
          id="client-name"
          v-model="name"
          :label="t('clients.fields.name')"
          :error="fieldError('name')"
          required
          autofocus
        />

        <fieldset class="grid gap-2">
          <legend class="mb-1 text-sm font-medium text-primary">
            {{ t('clients.fields.rights') }}
          </legend>
          <RadioGroup
            v-model="rights"
            class="grid gap-2"
          >
            <label
              v-for="option in rightsOptions"
              :key="option"
              class="flex cursor-pointer items-start gap-3 rounded-control border border-border px-3 py-2.5 transition-colors duration-100 has-data-[state=checked]:border-border-strong has-data-[state=checked]:bg-fill"
            >
              <RadioGroupItem
                :value="option"
                class="mt-0.5"
              />
              <span class="grid gap-0.5">
                <span class="text-sm font-medium text-primary">{{
                  t(`clients.rights.${option}`)
                }}</span>
                <span class="text-sm text-muted">{{ t(`clients.rightsHint.${option}`) }}</span>
              </span>
            </label>
          </RadioGroup>
        </fieldset>

        <div class="flex justify-end gap-2">
          <Button
            type="button"
            variant="ghost"
            @click="close"
          >
            {{ t('actions.cancel') }}
          </Button>
          <Button
            variant="primary"
            type="submit"
            :loading="create.isPending.value || update.isPending.value"
            :disabled="!name.trim()"
          >
            {{ client ? t('actions.save') : t('clients.create') }}
          </Button>
        </div>
      </form>
    </DialogContent>
  </Dialog>
</template>
