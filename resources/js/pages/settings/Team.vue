<script setup lang="ts">
import { toast } from 'vue-sonner'

import { api } from '~/api'
import SettingsPage from '~/components/account/SettingsPage.vue'
import SettingsSection from '~/components/account/SettingsSection.vue'
import FormField from '~/components/FormField.vue'
import { Button } from '~/components/ui/button'
import { useAuth } from '~/composables/useAuth'
import { useFormErrors } from '~/composables/useFormErrors'
import { usePageMeta } from '~/composables/usePageMeta'
import { useUnsavedChanges } from '~/composables/useUnsavedChanges'
import { useI18n } from '~/plugins/i18n'

/** The team the app is open in: its name, as clients and colleagues read it. */
const { t } = useI18n()
const auth = useAuth()
const errors = useFormErrors()

usePageMeta(() => ({ title: t('team.title') }))

const current = computed(() => auth.me.value?.team?.name ?? '')
const name = ref(current.value)
const saving = ref(false)
const dirty = computed(() => name.value.trim() !== current.value)

// A rename by a colleague, or a team that loads late, fills an untouched field.
watch(current, (value, previous) => {
  if (name.value.trim() === previous) name.value = value
})

useUnsavedChanges(() => dirty.value && !saving.value)

const save = async () => {
  saving.value = true
  errors.clear()
  try {
    await api.teams.update({ name: name.value.trim() })
    await auth.refresh()
    toast.success(t('team.saved'))
  } catch (error) {
    errors.capture(error)
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <SettingsPage :description="t('team.description')">
    <SettingsSection
      id="team-name"
      :title="t('team.name.title')"
      :description="t('team.name.description')"
    >
      <form
        id="team-form"
        class="grid gap-5"
        @submit.prevent="save"
      >
        <FormField
          id="team-name-field"
          v-model="name"
          autocomplete="organization"
          :label="t('team.name.label')"
          :error="errors.fields.value.name"
          maxlength="255"
          required
        />
        <p
          v-if="errors.message.value"
          class="text-sm text-destructive"
        >
          {{ errors.message.value }}
        </p>
      </form>

      <template #footer>
        <Button
          variant="primary"
          type="submit"
          form="team-form"
          :loading="saving"
          :disabled="!dirty || name.trim() === ''"
        >
          {{ t('actions.save') }}
        </Button>
      </template>
    </SettingsSection>
  </SettingsPage>
</template>
