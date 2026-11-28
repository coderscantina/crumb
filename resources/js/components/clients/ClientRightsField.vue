<script setup lang="ts">
import { RadioGroup, RadioGroupItem } from '~/components/ui/radio-group'
import { useI18n } from '~/plugins/i18n'

/** What a client's people may do with its projects: one of three, each said in a sentence. */
defineProps<{ disabled?: boolean }>()

const rights = defineModel<App.Enums.ClientRights>({ required: true })

const { t } = useI18n()

const options: App.Enums.ClientRights[] = ['read-only', 'approve', 'edit']
</script>

<template>
  <fieldset class="grid gap-2">
    <legend class="mb-1.5 text-sm font-medium text-primary select-none">
      {{ t('clients.fields.rights') }}
    </legend>
    <RadioGroup
      v-model="rights"
      :disabled="disabled"
      class="grid gap-2"
    >
      <label
        v-for="option in options"
        :key="option"
        class="flex items-start gap-3 rounded-control border border-border px-3 py-2.5 transition-colors duration-100 has-data-[state=checked]:border-border-strong has-data-[state=checked]:bg-fill"
        :class="disabled ? 'opacity-70' : 'cursor-pointer'"
      >
        <RadioGroupItem
          :value="option"
          class="mt-0.5"
        />
        <span class="grid gap-0.5">
          <span class="text-sm font-medium text-primary">{{ t(`clients.rights.${option}`) }}</span>
          <span class="text-sm text-muted">{{ t(`clients.rightsHint.${option}`) }}</span>
        </span>
      </label>
    </RadioGroup>
  </fieldset>
</template>
