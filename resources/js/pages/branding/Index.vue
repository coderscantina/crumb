<script setup lang="ts">
import { ValidationError } from '@kit/reactive-vue'
import { toast } from 'vue-sonner'

import SettingsPage from '~/components/account/SettingsPage.vue'
import SettingsSection from '~/components/account/SettingsSection.vue'
import LogoField from '~/components/branding/LogoField.vue'
import { Button } from '~/components/ui/button'
import { InputField } from '~/components/ui/form'
import { useAuth } from '~/composables/useAuth'
import { useBrand } from '~/composables/useBrand'
import { usePageMeta } from '~/composables/usePageMeta'
import { useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * The team's white label: what its people, client people above all, see in
 * the admin and in mails instead of crumb. An empty field keeps the install
 * brand. Owners and admins only.
 */
const { t } = useI18n()
const auth = useAuth()
const brand = useBrand()

usePageMeta(() => ({ title: t('branding.title'), description: t('branding.description') }))

const branding = useReactiveQuery('branding.show')

type Fields = App.Data.UpdateBrandingArgs
const empty = (): Fields => ({ name: null, accent: null, supportEmail: null, supportUrl: null })
const form = ref<Fields>(empty())

const saved = computed<Fields>(() => {
  const data = branding.data.value
  return data
    ? {
        name: data.name,
        accent: data.accent,
        supportEmail: data.supportEmail,
        supportUrl: data.supportUrl,
      }
    : empty()
})
watch(saved, (value) => (form.value = { ...value }), { immediate: true })

/** An empty field is a null: the install brand fills it. */
const normalised = computed<Fields>(() => {
  const blankToNull = (value: string | null) => (value?.trim() ? value.trim() : null)
  return {
    name: blankToNull(form.value.name),
    accent: blankToNull(form.value.accent),
    supportEmail: blankToNull(form.value.supportEmail),
    supportUrl: blankToNull(form.value.supportUrl),
  }
})
const dirty = computed(() => JSON.stringify(normalised.value) !== JSON.stringify(saved.value))

const save = useReactiveMutation('branding.update')
const fieldError = (field: keyof Fields) =>
  save.error.value instanceof ValidationError ? save.error.value.errors[field]?.[0] : undefined

const submit = () =>
  save.mutate(normalised.value, {
    onSuccess: async () => {
      await auth.refresh()
      toast.success(t('branding.saved'))
    },
  })

/**
 * From the upload's own answer: a REST write reaches the live query only
 * once its recompute runs, which on a shared host waits for cron.
 */
const logoUrl = ref<string | null>(null)
watch(
  () => branding.data.value?.logoUrl,
  (value) => (logoUrl.value = value ?? null),
  { immediate: true }
)

const onLogoChanged = async (result: App.Data.BrandingData) => {
  logoUrl.value = result.logoUrl
  await auth.refresh()
  toast.success(t('branding.logo.saved'))
}

const accentPicker = computed(() =>
  /^#[0-9a-f]{6}$/i.test(form.value.accent ?? '') ? form.value.accent : '#0f6b5c'
)
</script>

<template>
  <SettingsPage>
    <SettingsSection
      id="logo"
      :title="t('branding.logo.title')"
      :description="t('branding.logo.description')"
    >
      <LogoField
        :logo-url="logoUrl"
        @changed="onLogoChanged"
      />
    </SettingsSection>

    <form
      class="divide-y divide-border"
      @submit.prevent="submit"
    >
      <SettingsSection
        id="identity"
        :title="t('branding.identity.title')"
        :description="t('branding.identity.description')"
      >
        <InputField
          id="branding-name"
          v-model="form.name"
          name="name"
          :label="t('branding.identity.name')"
          :placeholder="brand.name"
          :error="fieldError('name')"
          class="sm:max-w-sm"
        />
        <InputField
          id="branding-accent"
          v-model="form.accent"
          name="accent"
          :label="t('branding.identity.accent')"
          :description="t('branding.identity.accentHint')"
          :placeholder="t('branding.identity.accentDefault')"
          :error="fieldError('accent')"
          class="sm:max-w-sm"
          input-class="font-mono"
        >
          <template #prepend>
            <input
              type="color"
              class="size-6 cursor-pointer rounded-sm border-0 bg-transparent p-0"
              :value="accentPicker"
              :aria-label="t('branding.identity.accentPick')"
              @input="form.accent = ($event.target as HTMLInputElement).value"
            />
          </template>
        </InputField>
      </SettingsSection>

      <SettingsSection
        id="support"
        :title="t('branding.support.title')"
        :description="t('branding.support.description')"
      >
        <InputField
          id="branding-support-email"
          v-model="form.supportEmail"
          name="supportEmail"
          type="email"
          :label="t('branding.support.email')"
          :error="fieldError('supportEmail')"
          class="sm:max-w-sm"
        />
        <InputField
          id="branding-support-url"
          v-model="form.supportUrl"
          name="supportUrl"
          type="url"
          :label="t('branding.support.url')"
          placeholder="https://"
          :error="fieldError('supportUrl')"
          class="sm:max-w-sm"
        />
        <template #footer>
          <Button
            type="submit"
            :disabled="!dirty || save.isPending.value"
          >
            {{ t('actions.save') }}
          </Button>
        </template>
      </SettingsSection>
    </form>
  </SettingsPage>
</template>
