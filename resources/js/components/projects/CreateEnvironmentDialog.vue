<script setup lang="ts">
import { ValidationError } from '@kit/reactive-vue'

import FormField from '~/components/FormField.vue'
import { Button } from '~/components/ui/button'
import { Dialog, DialogContent, DialogHeaderCombined } from '~/components/ui/dialog'
import { RadioGroup, RadioGroupItem } from '~/components/ui/radio-group'
import { useReactiveMutation } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * Adds a test environment to a production project, as a copy of production
 * or empty, and opens it. Domains and the cookie domain are the
 * environment's own, so a copy starts without them; it takes the links.
 */
const props = defineProps<{ productionId: string; projectName: string }>()
const open = defineModel<boolean>('open', { default: false })

const { t } = useI18n()
const router = useRouter()

const name = ref('')
const start = ref<'copy' | 'empty'>('copy')

watch(open, (value) => {
  if (!value) return
  name.value = ''
  start.value = 'copy'
})

const create = useReactiveMutation('projects.createEnvironment', {
  onSuccess: (environment) => {
    open.value = false
    void router.push({ name: 'project-settings', params: { id: environment.id } })
  },
})

const fieldError = (field: string): string | undefined => {
  const error = create.error.value
  return error instanceof ValidationError ? error.first(field) : undefined
}

const save = () =>
  create.mutate({ projectId: props.productionId, name: name.value, copy: start.value === 'copy' })
</script>

<template>
  <Dialog v-model:open="open">
    <DialogContent class="max-w-lg">
      <DialogHeaderCombined
        :title="t('projects.environments.createTitle')"
        :description="t('projects.environments.createDescription', { project: projectName })"
      />
      <form
        class="grid gap-4"
        data-environment-form
        @submit.prevent="save"
      >
        <FormField
          id="environment-name"
          v-model="name"
          :label="t('projects.environments.name')"
          :description="t('projects.environments.nameHint')"
          :error="fieldError('name') ?? fieldError('projectId')"
          required
          autofocus
        />
        <fieldset class="grid gap-2">
          <legend class="mb-1.5 text-sm font-medium text-primary select-none">
            {{ t('projects.environments.start') }}
          </legend>
          <RadioGroup
            v-model="start"
            class="grid gap-2"
          >
            <label
              v-for="option in ['copy', 'empty'] as const"
              :key="option"
              class="flex cursor-pointer items-start gap-3 rounded-control border border-border px-3 py-2.5 transition-colors duration-100 has-data-[state=checked]:border-border-strong has-data-[state=checked]:bg-fill"
            >
              <RadioGroupItem
                :value="option"
                class="mt-0.5"
              />
              <span class="grid gap-0.5">
                <span class="text-sm font-medium text-primary">
                  {{ t(`projects.environments.starts.${option}`) }}
                </span>
                <span class="text-sm text-muted">
                  {{ t(`projects.environments.startsHint.${option}`) }}
                </span>
              </span>
            </label>
          </RadioGroup>
        </fieldset>
        <div class="flex justify-end gap-2">
          <Button
            type="button"
            variant="ghost"
            @click="open = false"
          >
            {{ t('actions.cancel') }}
          </Button>
          <Button
            type="submit"
            variant="default"
            :loading="create.isPending.value"
          >
            {{ t('projects.environments.createAction') }}
          </Button>
        </div>
      </form>
    </DialogContent>
  </Dialog>
</template>
