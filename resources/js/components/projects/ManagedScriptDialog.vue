<script setup lang="ts">
import { type ConflictError, ValidationError } from '@kit/reactive-vue'

import FormField from '~/components/FormField.vue'
import { Button } from '~/components/ui/button'
import { Dialog, DialogContent, DialogHeaderCombined } from '~/components/ui/dialog'
import { SelectField } from '~/components/ui/form'
import { useReactiveMutation } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * Adds a managed script from a template, or changes the parameters of one.
 * The template decides which values there are to fill; the server checks
 * each against the template's pattern.
 */
const props = defineProps<{
  projectId: string
  templates: App.Data.ScriptTemplateData[]
  script: App.Data.ManagedScriptData | null
}>()
const open = defineModel<boolean>('open', { default: false })

const { t } = useI18n()

const picked = ref('')
const values = ref<Record<string, string>>({})
const version = ref(1)

const template = computed(() =>
  props.templates.find((candidate) => candidate.key === (props.script?.template ?? picked.value))
)

const fill = (row: App.Data.ManagedScriptData | null) => {
  values.value = { ...row?.parameters }
  version.value = row?.version ?? 1
}

watch(open, (value) => {
  if (!value) return
  picked.value = ''
  fill(props.script)
})

watch(template, (next) => {
  if (props.script || !next) return
  values.value = Object.fromEntries(
    next.parameters.map((parameter) => [parameter.key, parameter.default ?? ''])
  )
})

const close = () => {
  open.value = false
}

const create = useReactiveMutation('managedScripts.create', { onSuccess: close })
const update = useReactiveMutation('managedScripts.update', {
  onSuccess: close,
  onConflict: (error: ConflictError<App.Data.ManagedScriptData>) => fill(error.current),
})

const fieldError = (field: string): string | undefined => {
  const error = create.error.value ?? update.error.value
  return error instanceof ValidationError ? error.first(field) : undefined
}

const save = () => {
  if (props.script) {
    update.mutate({ id: props.script.id, version: version.value, parameters: values.value })
  } else {
    create.mutate({ projectId: props.projectId, template: picked.value, parameters: values.value })
  }
}
</script>

<template>
  <Dialog v-model:open="open">
    <DialogContent class="max-h-[90vh] max-w-lg overflow-y-auto">
      <DialogHeaderCombined
        :title="script ? t('projects.scripts.editTitle') : t('projects.scripts.createTitle')"
        :description="script ? undefined : t('projects.scripts.createDescription')"
      />
      <form
        class="grid gap-4"
        @submit.prevent="save"
      >
        <SelectField
          v-if="!script"
          id="script-template"
          v-model="picked"
          name="template"
          :label="t('projects.scripts.template')"
          :placeholder="t('projects.scripts.pickTemplate')"
          :error="fieldError('template')"
          :options="templates.map((entry) => ({ value: entry.key, label: entry.name }))"
        />

        <template v-if="template">
          <p
            v-if="script"
            class="text-sm font-medium text-primary"
          >
            {{ template.name }}
          </p>
          <FormField
            v-for="parameter in template.parameters"
            :id="`script-${parameter.key}`"
            :key="parameter.key"
            v-model="values[parameter.key]"
            :label="parameter.label"
            :description="t('projects.scripts.example', { example: parameter.example })"
            :error="fieldError(`parameters.${parameter.key}`)"
            required
          />
          <p
            v-if="template.parameters.length === 0"
            class="text-sm text-muted"
          >
            {{ t('projects.scripts.noParameters') }}
          </p>
          <p
            v-if="template.note"
            class="text-sm text-muted"
          >
            {{ template.note }}
          </p>
          <p class="text-sm text-muted">
            {{
              t('projects.scripts.runsWith', {
                service: template.serviceName,
                category: t(`projects.categories.${template.category}`),
              })
            }}
            <a
              :href="template.source"
              target="_blank"
              rel="noreferrer"
              class="underline underline-offset-2"
              >{{ t('projects.scripts.source') }}</a
            >
          </p>
        </template>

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
            :disabled="!template"
            :loading="create.isPending.value || update.isPending.value"
          >
            {{ script ? t('actions.save') : t('projects.scripts.add') }}
          </Button>
        </div>
      </form>
    </DialogContent>
  </Dialog>
</template>
