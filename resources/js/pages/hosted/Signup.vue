<script setup lang="ts">
import { useQuery } from '@tanstack/vue-query'

import { api } from '~/api'
import AuthPanel from '~/components/app/AuthPanel.vue'
import FormField from '~/components/FormField.vue'
import { Alert } from '~/components/ui/alert'
import { Button } from '~/components/ui/button'
import { useAuth } from '~/composables/useAuth'
import { useFormErrors } from '~/composables/useFormErrors'
import { usePageMeta } from '~/composables/usePageMeta'
import { queryKeys } from '~/lib/query-keys'
import { useI18n } from '~/plugins/i18n'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuth()
const errors = useFormErrors()

const id = computed(() => String(route.params.id ?? ''))
const token = computed(() => (typeof route.query.token === 'string' ? route.query.token : ''))

const signup = useQuery({
  queryKey: computed(() => queryKeys.publicSignup(id.value, token.value)),
  queryFn: () => api.hosted.signup(id.value, token.value),
  enabled: computed(() => id.value !== '' && token.value !== ''),
  retry: false,
})

const form = reactive({ agency: '', name: '', password: '', password_confirmation: '' })
const loading = ref(false)

watch(
  () => signup.data.value,
  (data) => {
    if (!data) return
    form.agency ||= data.agency ?? ''
    form.name ||= data.name ?? ''
  },
  { immediate: true }
)

usePageMeta(() => ({ title: t('hosted.signup.title') }))

// A signed-in person with the invited address adds the team to their account.
const registering = computed(() => !auth.isAuthenticated.value)
const mustSignIn = computed(() => registering.value && signup.data.value?.accountExists === true)
const mismatch = computed(
  () => form.password_confirmation.length > 0 && form.password !== form.password_confirmation
)

const submit = async () => {
  if (loading.value || mismatch.value) return

  loading.value = true
  errors.clear()
  try {
    await api.hosted.completeSignup(
      id.value,
      registering.value
        ? { token: token.value, ...form }
        : { token: token.value, agency: form.agency }
    )
    await auth.refresh()
    await router.push({ name: 'dpa' })
  } catch (error) {
    errors.capture(error)
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <AuthPanel
    :title="t('hosted.signup.title')"
    :description="t('hosted.signup.description')"
  >
    <Alert
      v-if="signup.isError.value || token === ''"
      color="destructive"
      icon="lucide:circle-alert"
    >
      {{ t('hosted.signup.invalid') }}
    </Alert>
    <p
      v-else-if="signup.isPending.value"
      class="text-sm text-muted"
    >
      {{ t('app.loading') }}
    </p>
    <template v-else-if="signup.data.value">
      <Alert
        v-if="mustSignIn"
        icon="lucide:log-in"
      >
        {{ t('hosted.signup.signInFirst', { email: signup.data.value.email }) }}
        <RouterLink
          :to="{ name: 'login', query: { return: route.fullPath } }"
          class="font-medium text-primary hover:underline"
        >
          {{ t('auth.login.submit') }}
        </RouterLink>
      </Alert>
      <form
        v-else
        class="grid gap-5"
        @submit.prevent="submit"
      >
        <FormField
          id="email"
          :model-value="signup.data.value.email"
          type="email"
          :label="t('auth.fields.email')"
          readonly
        />
        <FormField
          id="agency"
          v-model="form.agency"
          autocomplete="organization"
          autofocus
          :label="t('hosted.fields.agency')"
          :description="t('hosted.signup.agencyHint')"
          :error="errors.fields.value.agency"
          required
        />
        <template v-if="registering">
          <FormField
            id="name"
            v-model="form.name"
            autocomplete="name"
            :label="t('auth.fields.name')"
            :error="errors.fields.value.name"
            required
          />
          <FormField
            id="password"
            v-model="form.password"
            type="password"
            autocomplete="new-password"
            :label="t('auth.fields.password')"
            :description="t('auth.fields.passwordHint')"
            :error="errors.fields.value.password"
            required
          />
          <FormField
            id="password_confirmation"
            v-model="form.password_confirmation"
            type="password"
            autocomplete="new-password"
            :label="t('auth.fields.passwordConfirmation')"
            :error="mismatch ? t('auth.fields.passwordMismatch') : undefined"
            required
          />
        </template>

        <Alert
          v-if="errors.message.value"
          color="destructive"
          icon="lucide:circle-alert"
        >
          {{ errors.message.value }}
        </Alert>

        <Button
          variant="primary"
          type="submit"
          class="w-full"
          :loading="loading"
        >
          {{ t('hosted.signup.submit') }}
        </Button>
        <p class="text-xs text-muted">{{ t('hosted.signup.next') }}</p>
      </form>
    </template>
  </AuthPanel>
</template>
