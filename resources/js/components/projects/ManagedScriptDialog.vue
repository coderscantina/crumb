<script setup lang="ts">
import { type ConflictError, ValidationError } from '@kit/reactive-vue'

import ScriptParameters from '~/components/projects/ScriptParameters.vue'
import { Button } from '~/components/ui/button'
import { Dialog, DialogContent, DialogHeaderCombined } from '~/components/ui/dialog'
import { useReactiveMutation } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * Changes the values of a managed script, such as its measurement ID. Adding
 * one goes through AddServiceDialog, which brings the service along.
 */
const props = defineProps<{
  templates: App.Data.ScriptTemplateData[]
  script: App.Data.ManagedScriptData | null
}>()
const open = defineModel<boolean>('open', { default: false })

const { t } = useI18n()

const values = ref<Record<string, string>>({})
const version = ref(1)
const conflict = ref(false)
const parameters = ref<InstanceType<typeof ScriptParameters> | null>(null)

const template = computed(() =>
  props.templates.find((candidate) => candidate.key === props.script?.template)
)

const fill = (row: App.Data.ManagedScriptData | null) => {
  values.value = { ...row?.parameters }
  version.value = row?.version ?? 1
}

watch(open, (value) => {
  if (!value) return
  conflict.value = false
  update.reset()
  fill(props.script)
})

const update = useReactiveMutation('managedScripts.update', {
  onSuccess: () => {
    open.value = false
  },
  // Someone else saved first: show what is stored now, and let the person decide again.
  onConflict: (error: ConflictError<App.Data.ManagedScriptData>) => {
    fill(error.current)
    conflict.value = true
  },
})

const fieldError = (key: string): string | undefined =>
  update.error.value instanceof ValidationError
    ? update.error.value.first(`parameters.${key}`)
    : undefined

const save = () => {
  if (!props.script || !parameters.value?.validate()) return
  update.mutate({ id: props.script.id, version: version.value, parameters: values.value })
}
</script>

<template>
  <Dialog v-model:open="open">
    <DialogContent class="max-w-lg">
      <DialogHeaderCombined
        :title="template?.name ?? t('projects.scripts.editTitle')"
        :description="t('projects.scripts.editDescription')"
      />
      <form
        class="grid gap-4"
        @submit.prevent="save"
      >
        <p
          v-if="conflict"
          class="rounded-control border border-warning/30 bg-warning/8 px-3 py-2.5 text-sm text-primary"
          role="alert"
        >
          {{ t('projects.conflict.reloaded') }}
        </p>
        <ScriptParameters
          v-if="template"
          ref="parameters"
          v-model="values"
          :template="template"
          :errors="fieldError"
        />
        <p
          v-if="template?.note"
          class="text-sm text-pretty text-muted"
        >
          {{ template.note }}
        </p>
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
            :disabled="!template"
            :loading="update.isPending.value"
          >
            {{ t('actions.save') }}
          </Button>
        </div>
      </form>
    </DialogContent>
  </Dialog>
</template>
