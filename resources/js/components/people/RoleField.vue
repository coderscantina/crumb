<script setup lang="ts">
import { RadioGroup, RadioGroupItem } from '~/components/ui/radio-group'
import { useRoleLabels } from '~/composables/useRoleLabels'
import { useI18n } from '~/plugins/i18n'

/** The role a person gets, each with a sentence on what it may do. */
defineProps<{ roles: App.Data.RoleData[]; error?: string }>()

const role = defineModel<string>({ required: true })

const { t } = useI18n()
const labels = useRoleLabels()
</script>

<template>
  <fieldset class="grid gap-2">
    <legend class="mb-1.5 text-sm font-medium text-primary select-none">
      {{ t('users.role') }}
    </legend>
    <RadioGroup
      v-model="role"
      class="grid gap-2"
    >
      <label
        v-for="entry in roles"
        :key="entry.key"
        class="flex cursor-pointer items-start gap-3 rounded-control border border-border px-3 py-2.5 transition-colors duration-100 has-data-[state=checked]:border-border-strong has-data-[state=checked]:bg-fill"
      >
        <RadioGroupItem
          :value="entry.key"
          class="mt-0.5"
        />
        <span class="grid gap-0.5">
          <span class="text-sm font-medium text-primary">
            {{ labels.name(entry.key, entry.name) }}
          </span>
          <span
            v-if="labels.hint(entry.key)"
            class="text-sm text-muted"
          >
            {{ labels.hint(entry.key) }}
          </span>
        </span>
      </label>
    </RadioGroup>
    <p
      v-if="error"
      class="text-xs text-destructive"
    >
      {{ error }}
    </p>
  </fieldset>
</template>
