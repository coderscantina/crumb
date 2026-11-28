<script setup lang="ts">
import { api } from '~/api'
import AuthPanel from '~/components/app/AuthPanel.vue'
import FormField from '~/components/FormField.vue'
import { Alert } from '~/components/ui/alert'
import { Button } from '~/components/ui/button'
import { Label } from '~/components/ui/label'
import { Textarea } from '~/components/ui/textarea'
import { useFormErrors } from '~/composables/useFormErrors'
import { usePageMeta } from '~/composables/usePageMeta'
import { useI18n } from '~/plugins/i18n'

const { t } = useI18n()
const errors = useFormErrors()

const form = reactive({ email: '', name: '', agency: '', note: '' })
const loading = ref(false)
const joined = ref(false)

usePageMeta(() => ({ title: t('hosted.waitlist.title') }))

const submit = async () => {
  if (loading.value) return

  loading.value = true
  errors.clear()
  try {
    await api.hosted.joinWaitlist({ ...form, note: form.note || undefined })
    joined.value = true
  } catch (error) {
    errors.capture(error)
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <AuthPanel
    :title="t('hosted.waitlist.title')"
    :description="t('hosted.waitlist.description')"
  >
    <Alert
      v-if="joined"
      color="success"
      variant="modern"
      icon="lucide:mail-check"
    >
      {{ t('hosted.waitlist.joined', { email: form.email }) }}
    </Alert>

    <form
      v-else
      class="grid gap-5"
      @submit.prevent="submit"
    >
      <FormField
        id="email"
        v-model="form.email"
        type="email"
        autocomplete="email"
        autofocus
        :label="t('auth.fields.email')"
        :error="errors.fields.value.email"
        required
      />
      <FormField
        id="name"
        v-model="form.name"
        autocomplete="name"
        :label="t('auth.fields.name')"
        :error="errors.fields.value.name"
        required
      />
      <FormField
        id="agency"
        v-model="form.agency"
        autocomplete="organization"
        :label="t('hosted.fields.agency')"
        :error="errors.fields.value.agency"
        required
      />
      <div class="grid gap-2">
        <Label for="note">{{ t('hosted.waitlist.note') }}</Label>
        <Textarea
          id="note"
          v-model="form.note"
          rows="3"
          maxlength="2000"
          :placeholder="t('hosted.waitlist.notePlaceholder')"
        />
      </div>

      <Alert
        v-if="errors.message.value"
        color="destructive"
        icon="lucide:circle-alert"
      >
        {{ errors.message.value }}
      </Alert>

      <Button
        variant="accent"
        type="submit"
        class="w-full"
        :loading="loading"
      >
        {{ t('hosted.waitlist.submit') }}
      </Button>
    </form>

    <template #footer>
      {{ t('auth.register.haveAccount') }}
      <RouterLink
        :to="{ name: 'login' }"
        class="font-medium text-primary hover:underline"
      >
        {{ t('auth.register.login') }}
      </RouterLink>
    </template>
  </AuthPanel>
</template>
