<script setup lang="ts">
import { ValidationError } from '@kit/reactive-vue'

import { Button } from '~/components/ui/button'
import { InputField } from '~/components/ui/form'
import { useAuth } from '~/composables/useAuth'
import { hasAbilityRequirement } from '~/lib/access-control'
import { useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/** How many months the team keeps consent records; owners and admins change it. */
const { t } = useI18n()
const auth = useAuth()
const manages = computed(() => hasAbilityRequirement(auth.me.value, 'consent.manage'))

const settings = useReactiveQuery('consentSettings.show')
const months = ref<string | number | null>(null)
watch(
  () => settings.data.value?.retentionMonths,
  (value) => {
    if (value !== undefined) months.value = value
  },
  { immediate: true }
)

const save = useReactiveMutation('consentSettings.update')
const error = computed(() =>
  save.error.value instanceof ValidationError
    ? save.error.value.errors.retentionMonths?.[0]
    : undefined
)
const dirty = computed(() => Number(months.value) !== settings.data.value?.retentionMonths)

const submit = () => save.mutate({ retentionMonths: Number(months.value) })
</script>

<template>
  <form
    class="grid gap-3"
    @submit.prevent="submit"
  >
    <InputField
      id="consent-retention"
      v-model="months"
      name="retentionMonths"
      type="number"
      :label="t('consent.retention.field')"
      :error="error"
      :readonly="!manages"
      min="1"
      :max="settings.data.value?.maxMonths ?? 120"
      class="sm:max-w-56"
      input-class="tabular-nums"
    >
      <template #append>
        <span class="text-sm text-muted select-none">{{ t('consent.retention.unit') }}</span>
      </template>
    </InputField>
    <div
      v-if="manages"
      class="flex"
    >
      <Button
        variant="primary"
        type="submit"
        :loading="save.isPending.value"
        :disabled="!dirty"
      >
        {{ t('actions.save') }}
      </Button>
    </div>
  </form>
</template>
