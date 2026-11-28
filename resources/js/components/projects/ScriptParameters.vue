<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import { InputField } from '~/components/ui/form'
import { useI18n } from '~/plugins/i18n'

/**
 * The values a script template needs, such as a measurement ID. Each field
 * checks what is typed against the template's pattern as soon as it could
 * be complete, so a wrong ID shows here and not after a publish. The server
 * checks the same pattern again.
 */
const props = defineProps<{
  template: App.Data.ScriptTemplateData
  /** The server's message for a parameter, by its key. */
  errors?: (key: string) => string | undefined
  readonly?: boolean
}>()
const values = defineModel<Record<string, string>>({ required: true })

const { t } = useI18n()
const id = useId()

/** Fields the person has left, or tried to submit: only those complain. */
const touched = ref(new Set<string>())

const matches = (parameter: App.Data.ScriptParameterData): boolean => {
  const value = values.value[parameter.key] ?? ''
  try {
    return new RegExp(parameter.pattern).test(value)
  } catch {
    // A pattern the browser cannot read is left to the server.
    return value !== ''
  }
}

const fields = computed(() =>
  props.template.parameters.map((parameter) => {
    const valid = matches(parameter)
    const filled = (values.value[parameter.key] ?? '') !== ''
    return {
      parameter,
      valid,
      error:
        props.errors?.(parameter.key) ??
        (!valid && touched.value.has(parameter.key)
          ? t(filled ? 'projects.scripts.invalid' : 'projects.scripts.required', {
              label: parameter.label,
              example: parameter.example,
            })
          : undefined),
    }
  })
)

const touch = (key: string) => {
  touched.value = new Set(touched.value).add(key)
}

defineExpose({
  /** Marks every field as tried and says whether all of them fit. */
  validate: (): boolean => {
    touched.value = new Set(props.template.parameters.map((parameter) => parameter.key))
    return fields.value.every((field) => field.valid)
  },
})

watch(
  () => props.template.key,
  () => {
    touched.value = new Set()
  }
)
</script>

<template>
  <div class="grid gap-4">
    <InputField
      v-for="{ parameter, valid, error } in fields"
      :id="`${id}-${parameter.key}`"
      :key="parameter.key"
      :model-value="values[parameter.key] ?? ''"
      @update:model-value="
        (value) => (values = { ...values, [parameter.key]: String(value).trim() })
      "
      :name="`script-${parameter.key}`"
      :label="parameter.label"
      :placeholder="parameter.example"
      :description="
        error ? undefined : t('projects.scripts.looksLike', { example: parameter.example })
      "
      :error="error"
      :readonly="readonly"
      input-class="font-mono"
      autocomplete="off"
      autocapitalize="off"
      spellcheck="false"
      required
      @blur="touch(parameter.key)"
    >
      <template #append>
        <Icon
          name="lucide:check"
          class="text-success"
          :class="{ invisible: !valid }"
          :aria-label="valid ? t('projects.scripts.valid') : undefined"
          :aria-hidden="!valid"
        />
      </template>
    </InputField>
  </div>
</template>
