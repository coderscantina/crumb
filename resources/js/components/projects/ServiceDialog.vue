<script setup lang="ts">
import { type ConflictError, ValidationError } from '@kit/reactive-vue'

import FormField from '~/components/FormField.vue'
import Icon from '~/components/Icon.vue'
import { Button } from '~/components/ui/button'
import { Checkbox } from '~/components/ui/checkbox'
import { Dialog, DialogContent, DialogHeaderCombined } from '~/components/ui/dialog'
import { SelectField } from '~/components/ui/form'
import { Input } from '~/components/ui/input'
import {
  InputGroup,
  InputGroupAddon,
  InputGroupInput,
  InputGroupText,
} from '~/components/ui/input-group'
import { Label } from '~/components/ui/label'
import { Textarea } from '~/components/ui/textarea'
import { lines } from '~/lib/lines'
import { useReactiveMutation } from '~/lib/reactive'
import { useI18n } from '~/plugins/i18n'

/**
 * Describes a service by hand, or edits one. Services from the catalogue
 * are added through AddServiceDialog. The key is what `data-crumb` names in
 * the site markup, so it is set once. `draft` prefills a new service, as a
 * scan finding does.
 */
const props = defineProps<{
  projectId: string
  categories: App.Data.CategoryData[]
  service: App.Data.ServiceData | null
  draft?: App.Data.CatalogEntryData | null
  /** Set when the draft is a catalogue entry: the service keeps its shipped descriptions. */
  draftCatalogKey?: string | null
}>()
const open = defineModel<boolean>('open', { default: false })

const { t } = useI18n()

const SIGNALS = [
  'ad_storage',
  'ad_user_data',
  'ad_personalization',
  'analytics_storage',
  'functionality_storage',
  'personalization_storage',
  'security_storage',
] as const

const conflict = ref(false)

const form = reactive({
  key: '',
  catalogKey: null as string | null,
  categoryId: '',
  name: '',
  vendor: '',
  description: '',
  privacyPolicyUrl: '',
  hosts: '',
  cookies: [] as App.Data.ServiceCookieData[],
  storage: [] as App.Data.ServiceStorageData[],
  consentMode: [] as string[],
  version: 1,
})

const categoryFor = (key: string) =>
  props.categories.find((category) => category.key === key)?.id ?? ''

const fill = (service: App.Data.ServiceData | App.Data.CatalogEntryData | null) => {
  const entry = service && 'category' in service ? service : null
  const row = service && 'categoryId' in service ? service : null
  form.key = row?.key ?? entry?.key ?? ''
  form.catalogKey = row?.catalogKey ?? (entry ? (props.draftCatalogKey ?? null) : null)
  form.categoryId =
    row?.categoryId ?? (entry ? categoryFor(entry.category) : categoryFor('functional'))
  form.name = service?.name ?? ''
  form.vendor = service?.vendor ?? ''
  form.description = service?.description ?? ''
  form.privacyPolicyUrl = service?.privacyPolicyUrl ?? ''
  form.hosts = (service?.hosts ?? []).join('\n')
  form.cookies = (service?.cookies ?? []).map((cookie) => ({ ...cookie }))
  form.storage = (service?.storage ?? []).map((item) => ({ ...item }))
  form.consentMode = [...(service?.consentMode ?? [])]
  form.version = row?.version ?? 1
}

watch(open, (value) => {
  if (!value) return
  conflict.value = false
  create.reset()
  update.reset()
  fill(props.service ?? props.draft ?? null)
})

const close = () => {
  open.value = false
}

const create = useReactiveMutation('services.create', { onSuccess: close })
const update = useReactiveMutation('services.update', {
  onSuccess: close,
  // Someone else saved first: show what is stored now, and let the person decide again.
  onConflict: (error: ConflictError<App.Data.ServiceData>) => {
    fill(error.current)
    conflict.value = true
  },
})

const errors = computed(() => {
  const error = create.error.value ?? update.error.value
  return error instanceof ValidationError ? error.errors : {}
})
const fieldError = (field: string): string | undefined =>
  errors.value[field]?.[0] ??
  Object.entries(errors.value).find(([key]) => key.startsWith(`${field}.`))?.[1][0]

const toggleSignal = (signal: string, on: boolean | 'indeterminate') => {
  form.consentMode =
    on === true ? [...form.consentMode, signal] : form.consentMode.filter((s) => s !== signal)
}

const save = () => {
  const fields = {
    categoryId: form.categoryId,
    name: form.name,
    vendor: form.vendor,
    description: form.description,
    privacyPolicyUrl: form.privacyPolicyUrl,
    hosts: lines(form.hosts),
    cookies: form.cookies.filter((cookie) => cookie.name.trim() !== ''),
    storage: form.storage.filter((item) => item.key.trim() !== ''),
    consentMode: form.consentMode,
  }

  if (props.service) update.mutate({ ...fields, id: props.service.id, version: form.version })
  else
    create.mutate({
      ...fields,
      projectId: props.projectId,
      key: form.key,
      catalogKey: form.catalogKey,
    })
}
</script>

<template>
  <Dialog v-model:open="open">
    <DialogContent class="max-h-[90vh] max-w-2xl overflow-y-auto">
      <DialogHeaderCombined
        :title="service ? t('projects.services.editTitle') : t('projects.services.customTitle')"
        :description="service ? undefined : t('projects.services.customDescription')"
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

        <div class="grid gap-4 sm:grid-cols-2">
          <FormField
            id="service-name"
            v-model="form.name"
            :label="t('projects.services.fields.name')"
            :error="fieldError('name')"
            required
          />
          <FormField
            id="service-vendor"
            v-model="form.vendor"
            :label="t('projects.services.fields.vendor')"
            :error="fieldError('vendor')"
            required
          />
          <FormField
            id="service-key"
            v-model="form.key"
            :label="t('projects.services.fields.key')"
            :description="t('projects.services.keyHint')"
            :error="fieldError('key')"
            :readonly="service !== null"
            required
          />
          <SelectField
            id="service-category"
            v-model="form.categoryId"
            name="categoryId"
            :label="t('projects.services.fields.category')"
            :options="
              categories.map((category) => ({
                value: category.id,
                label: category.name ?? t(`projects.categories.${category.key}`),
              }))
            "
            :error="fieldError('categoryId')"
          />
        </div>

        <div class="grid gap-1.5">
          <Label for="service-description">{{ t('projects.services.fields.description') }}</Label>
          <Textarea
            id="service-description"
            v-model="form.description"
            :rows="2"
          />
          <p
            v-if="form.catalogKey"
            class="text-xs text-muted"
          >
            {{ t('projects.services.shippedDescription') }}
          </p>
          <p
            v-if="fieldError('description')"
            class="text-xs text-destructive"
          >
            {{ fieldError('description') }}
          </p>
        </div>

        <FormField
          id="service-privacy"
          v-model="form.privacyPolicyUrl"
          type="url"
          :label="t('projects.services.fields.privacyPolicyUrl')"
          :error="fieldError('privacyPolicyUrl')"
          required
        />

        <div class="grid gap-1.5">
          <Label for="service-hosts">{{ t('projects.services.fields.hosts') }}</Label>
          <Textarea
            id="service-hosts"
            v-model="form.hosts"
            :rows="2"
            placeholder="www.googletagmanager.com"
            class="font-mono text-sm"
          />
          <p class="text-xs text-muted">{{ t('projects.services.hostsHint') }}</p>
          <p
            v-if="fieldError('hosts')"
            class="text-xs text-destructive"
          >
            {{ fieldError('hosts') }}
          </p>
        </div>

        <fieldset class="grid gap-2">
          <legend class="mb-1 text-sm font-medium text-primary">
            {{ t('projects.services.fields.cookies') }}
          </legend>
          <div
            v-for="(cookie, index) in form.cookies"
            :key="index"
            class="grid grid-cols-[minmax(0,1fr)_7rem_auto] items-center gap-2"
          >
            <Input
              v-model="cookie.name"
              class="font-mono text-sm"
              :aria-label="t('projects.services.cookieName')"
              placeholder="_ga"
            />
            <InputGroup>
              <InputGroupInput
                :model-value="cookie.retentionDays ?? ''"
                type="number"
                min="0"
                class="tabular-nums"
                :aria-label="t('projects.services.retention')"
                :placeholder="t('projects.services.session')"
                @update:model-value="
                  (value: string | number) =>
                    (cookie.retentionDays = value === '' ? null : Number(value))
                "
              />
              <InputGroupAddon align="inline-end">
                <InputGroupText>{{ t('projects.services.days') }}</InputGroupText>
              </InputGroupAddon>
            </InputGroup>
            <Button
              type="button"
              variant="ghost"
              size="icon"
              :aria-label="t('actions.remove')"
              @click="form.cookies.splice(index, 1)"
            >
              <Icon name="lucide:x" />
            </Button>
          </div>
          <p
            v-if="fieldError('cookies')"
            class="text-xs text-destructive"
          >
            {{ fieldError('cookies') }}
          </p>
          <Button
            type="button"
            variant="outline"
            size="sm"
            class="justify-self-start"
            @click="form.cookies.push({ name: '', retentionDays: 365 })"
          >
            <Icon name="lucide:plus" />
            {{ t('projects.services.addCookie') }}
          </Button>
        </fieldset>

        <fieldset class="grid gap-2">
          <legend class="mb-1 text-sm font-medium text-primary">
            {{ t('projects.services.fields.storage') }}
          </legend>
          <div
            v-for="(item, index) in form.storage"
            :key="index"
            class="grid grid-cols-[7.5rem_minmax(0,1fr)_auto] items-center gap-2"
          >
            <SelectField
              v-model="item.type"
              :name="`storage-${index}`"
              :options="[
                { value: 'local', label: 'localStorage' },
                { value: 'session', label: 'sessionStorage' },
              ]"
            />
            <Input
              v-model="item.key"
              class="font-mono text-sm"
              :aria-label="t('projects.services.storageKey')"
            />
            <Button
              type="button"
              variant="ghost"
              size="icon"
              :aria-label="t('actions.remove')"
              @click="form.storage.splice(index, 1)"
            >
              <Icon name="lucide:x" />
            </Button>
          </div>
          <Button
            type="button"
            variant="outline"
            size="sm"
            class="justify-self-start"
            @click="form.storage.push({ type: 'local', key: '' })"
          >
            <Icon name="lucide:plus" />
            {{ t('projects.services.addStorage') }}
          </Button>
        </fieldset>

        <fieldset class="grid gap-2">
          <legend class="mb-1 text-sm font-medium text-primary">
            {{ t('projects.services.fields.consentMode') }}
          </legend>
          <div class="grid gap-x-4 gap-y-1.5 sm:grid-cols-2">
            <label
              v-for="signal in SIGNALS"
              :key="signal"
              class="flex items-center gap-2 text-sm"
            >
              <Checkbox
                :model-value="form.consentMode.includes(signal)"
                @update:model-value="(on) => toggleSignal(signal, on)"
              />
              <code class="font-mono text-xs">{{ signal }}</code>
            </label>
          </div>
        </fieldset>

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
            :loading="create.isPending.value || update.isPending.value"
            :disabled="!form.key || !form.name"
          >
            {{ service ? t('actions.save') : t('projects.services.add') }}
          </Button>
        </div>
      </form>
    </DialogContent>
  </Dialog>
</template>
