<script setup lang="ts">
import { type ConflictError, ValidationError } from '@kit/reactive-vue'

import SettingsSection from '~/components/account/SettingsSection.vue'
import Icon from '~/components/Icon.vue'
import { Badge } from '~/components/ui/badge'
import { Button } from '~/components/ui/button'
import { Checkbox } from '~/components/ui/checkbox'
import { SelectField } from '~/components/ui/form'
import { Input } from '~/components/ui/input'
import { Label } from '~/components/ui/label'
import { Skeleton } from '~/components/ui/skeleton'
import { Switch } from '~/components/ui/switch'
import { useFormat } from '~/composables/useFormat'
import { useProjectAccess } from '~/composables/useProjectAccess'
import { useUnsavedChanges } from '~/composables/useUnsavedChanges'
import { useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { sameJson } from '~/lib/same-json'
import { useI18n } from '~/plugins/i18n'

/**
 * IAB TCF for one project (decision 0007): whether the banner runs TCF, the
 * vendors of the Global Vendor List the publisher works with, the
 * publisher's country, and which vendor each service belongs to. TCF only
 * reaches the published banner when the installation has a CMP ID.
 */
const props = defineProps<{ project: App.Data.ProjectData }>()

const { t } = useI18n()
const { date } = useFormat()
const access = useProjectAccess(() => props.project)

const SHOWN = 50

const data = useReactiveQuery('tcfSettings.show', () => ({ projectId: props.project.id }))
const list = useReactiveQuery('tcfSettings.vendors')

type Form = Pick<App.Data.UpdateTcfSettingArgs, 'enabled' | 'vendors' | 'publisherCountryCode'> & {
  services: Record<string, number | null>
}

const fromData = (settings: App.Data.TcfSettingData): Form => ({
  enabled: settings.enabled,
  vendors: [...settings.vendors],
  publisherCountryCode: settings.publisherCountryCode,
  services: Object.fromEntries(settings.services.map((service) => [service.id, service.tcfVendor])),
})

const form = ref<Form | null>(data.data.value ? fromData(data.data.value) : null)
const dirty = computed(
  () => !!form.value && !!data.data.value && !sameJson(form.value, fromData(data.data.value))
)

watch(
  () => data.data.value,
  (settings) => {
    if (settings && !dirty.value) form.value = fromData(settings)
  },
  { deep: true, immediate: true }
)

const names = computed(
  () => new Map((list.data.value ?? []).map((vendor) => [vendor.id, vendor.name]))
)
const selected = computed(() =>
  (form.value?.vendors ?? []).map((id) => ({ id, name: names.value.get(id) ?? `#${id}` }))
)

const search = ref('')
const matches = computed(() => {
  const term = search.value.trim().toLowerCase()
  const vendors = list.data.value ?? []
  const found = term
    ? vendors.filter(
        (vendor) => vendor.name.toLowerCase().includes(term) || String(vendor.id) === term
      )
    : vendors
  return { shown: found.slice(0, SHOWN), total: found.length }
})

const toggleVendor = (id: number, on: boolean) => {
  if (!form.value) return
  const vendors = new Set(form.value.vendors)
  if (on) vendors.add(id)
  else vendors.delete(id)
  form.value.vendors = [...vendors].sort((a, b) => a - b)
  for (const [service, vendor] of Object.entries(form.value.services)) {
    if (vendor !== null && !vendors.has(vendor)) form.value.services[service] = null
  }
}

const save = useReactiveMutation('tcfSettings.update', {
  onConflict: (error: ConflictError<App.Data.TcfSettingData>) => {
    if (!dirty.value) form.value = fromData(error.current)
  },
})

const errors = computed(() =>
  save.error.value instanceof ValidationError ? save.error.value.errors : {}
)
const fieldError = (field: string) =>
  errors.value[field]?.[0] ??
  Object.entries(errors.value).find(([key]) => key.startsWith(`${field}.`))?.[1][0]

useUnsavedChanges(() => dirty.value)

const submit = () => {
  if (!form.value || !data.data.value) return
  const country = form.value.publisherCountryCode?.trim().toUpperCase() ?? ''
  save.mutate({
    projectId: props.project.id,
    version: data.data.value.version,
    enabled: form.value.enabled,
    vendors: form.value.vendors,
    publisherCountryCode: country === '' ? null : country,
    services: Object.entries(form.value.services).map(([id, tcfVendor]) => ({ id, tcfVendor })),
  })
}

const NONE = 'none'
const serviceOptions = computed(() => [
  { value: NONE, label: t('projects.tcf.noVendor') },
  ...selected.value.map((vendor) => ({ value: String(vendor.id), label: vendor.name })),
])
</script>

<template>
  <div
    v-if="!form || !data.data.value"
    class="grid gap-3"
  >
    <Skeleton class="h-24 rounded-panel" />
    <Skeleton class="h-64 rounded-panel" />
  </div>

  <form
    v-else
    class="grid gap-6"
    @submit.prevent="submit"
  >
    <div class="divide-y divide-border">
      <SettingsSection
        :title="t('projects.tcf.title')"
        :description="t('projects.tcf.description')"
      >
        <p
          v-if="data.data.value.cmpId === null"
          class="rounded-control border border-border bg-fill px-3 py-2.5 text-sm text-muted"
        >
          {{ t('projects.tcf.off') }}
        </p>
        <dl
          v-else
          class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1 text-sm"
        >
          <dt class="text-muted">{{ t('projects.tcf.cmpId') }}</dt>
          <dd class="tabular-nums">{{ data.data.value.cmpId }}</dd>
          <dt class="text-muted">{{ t('projects.tcf.gvl') }}</dt>
          <dd>
            <template v-if="data.data.value.gvlVersion !== null && data.data.value.gvlUpdatedAt">
              {{
                t('projects.tcf.gvlVersion', {
                  version: data.data.value.gvlVersion,
                  date: date(data.data.value.gvlUpdatedAt),
                })
              }}
            </template>
            <template v-else>{{ t('projects.tcf.noGvl') }}</template>
          </dd>
        </dl>
        <label
          class="flex items-center justify-between gap-4 rounded-control border border-border px-3 py-2.5"
        >
          <span class="grid gap-0.5">
            <span class="text-sm font-medium text-primary">{{ t('projects.tcf.enabled') }}</span>
            <span class="text-sm text-muted">{{ t('projects.tcf.enabledHint') }}</span>
          </span>
          <Switch
            v-model="form.enabled"
            :disabled="!access.canEdit.value"
          />
        </label>
        <p
          v-if="fieldError('enabled')"
          class="text-xs text-destructive"
        >
          {{ fieldError('enabled') }}
        </p>
      </SettingsSection>

      <SettingsSection
        :title="t('projects.tcf.country')"
        :description="t('projects.tcf.countryHint')"
      >
        <div class="grid max-w-32 gap-1.5">
          <Label for="tcf-country">{{ t('projects.tcf.countryLabel') }}</Label>
          <Input
            id="tcf-country"
            v-model="form.publisherCountryCode"
            class="font-mono text-sm uppercase"
            maxlength="2"
            placeholder="AT"
            :readonly="!access.canEdit.value"
          />
        </div>
        <p
          v-if="fieldError('publisherCountryCode')"
          class="text-xs text-destructive"
        >
          {{ fieldError('publisherCountryCode') }}
        </p>
      </SettingsSection>

      <SettingsSection
        :title="t('projects.tcf.vendors')"
        :description="t('projects.tcf.vendorsHint')"
      >
        <div
          v-if="selected.length"
          class="flex flex-wrap gap-1.5"
        >
          <Badge
            v-for="vendor in selected"
            :key="vendor.id"
            variant="secondary"
            class="gap-1"
          >
            {{ vendor.name }}
            <button
              v-if="access.canEdit.value"
              type="button"
              class="-mr-1 rounded-full p-0.5 hover:bg-fill"
              :aria-label="t('projects.tcf.removeVendor', { vendor: vendor.name })"
              @click="toggleVendor(vendor.id, false)"
            >
              <Icon
                name="lucide:x"
                class="size-3"
              />
            </button>
          </Badge>
        </div>
        <p
          v-else
          class="text-sm text-muted"
        >
          {{ t('projects.tcf.noVendors') }}
        </p>

        <template v-if="access.canEdit.value">
          <Input
            v-model="search"
            type="search"
            :aria-label="t('projects.tcf.search')"
            :placeholder="t('projects.tcf.search')"
          />
          <ul
            class="max-h-80 divide-y divide-border overflow-y-auto rounded-control border border-border"
          >
            <li
              v-for="vendor in matches.shown"
              :key="vendor.id"
            >
              <label class="flex cursor-pointer items-center gap-3 px-3 py-2 text-sm hover:bg-fill">
                <Checkbox
                  :model-value="form.vendors.includes(vendor.id)"
                  @update:model-value="(on) => toggleVendor(vendor.id, on === true)"
                />
                <span class="min-w-0 flex-1 truncate">{{ vendor.name }}</span>
                <span class="text-xs text-muted tabular-nums">{{ vendor.id }}</span>
              </label>
            </li>
            <li
              v-if="matches.total === 0"
              class="px-3 py-2 text-sm text-muted"
            >
              {{ t('projects.tcf.noMatches') }}
            </li>
          </ul>
          <p
            v-if="matches.total > matches.shown.length"
            class="text-xs text-muted"
          >
            {{ t('projects.tcf.more', { shown: matches.shown.length, total: matches.total }) }}
          </p>
        </template>
        <p
          v-if="fieldError('vendors')"
          class="text-xs text-destructive"
        >
          {{ fieldError('vendors') }}
        </p>
      </SettingsSection>

      <SettingsSection
        :title="t('projects.tcf.services')"
        :description="t('projects.tcf.servicesHint')"
      >
        <p
          v-if="data.data.value.services.length === 0"
          class="text-sm text-muted"
        >
          {{ t('projects.tcf.noServices') }}
        </p>
        <div class="grid gap-3 @lg:grid-cols-2">
          <SelectField
            v-for="service in data.data.value.services"
            :id="`tcf-service-${service.id}`"
            :key="service.id"
            :label="service.name"
            :description="service.key"
            :model-value="String(form.services[service.id] ?? NONE)"
            :name="`tcf-service-${service.id}`"
            :disabled="!access.canEdit.value"
            :options="serviceOptions"
            @update:model-value="
              (value) => form && (form.services[service.id] = value === NONE ? null : Number(value))
            "
          />
        </div>
        <p
          v-if="fieldError('services')"
          class="text-xs text-destructive"
        >
          {{ fieldError('services') }}
        </p>
      </SettingsSection>
    </div>

    <div
      v-if="access.canEdit.value"
      class="flex justify-end"
    >
      <Button
        variant="primary"
        type="submit"
        :loading="save.isPending.value"
        :disabled="!dirty"
      >
        {{ t('projects.tcf.save') }}
      </Button>
    </div>
  </form>
</template>
