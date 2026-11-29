<script setup lang="ts">
import { type ConflictError, ValidationError } from '@kit/reactive-vue'

import SettingsSection from '~/components/account/SettingsSection.vue'
import Icon from '~/components/Icon.vue'
import { Button } from '~/components/ui/button'
import { SelectField } from '~/components/ui/form'
import { Input } from '~/components/ui/input'
import { Label } from '~/components/ui/label'
import { RadioGroup, RadioGroupItem } from '~/components/ui/radio-group'
import { useProjectAccess } from '~/composables/useProjectAccess'
import { useUnsavedChanges } from '~/composables/useUnsavedChanges'
import { useReactiveMutation } from '~/lib/reactive'
import { sameJson } from '~/lib/same-json'
import { useI18n } from '~/plugins/i18n'

/**
 * The consent policy: the mode where no override applies, the mode per
 * region, how long a reject holds and how long any choice holds. The EEA, the UK and Switzerland stay
 * opt-in (decision 0006): picking opt-out as the default adds their
 * overrides, and the server refuses opt-out there.
 */
const props = defineProps<{ project: App.Data.ProjectData }>()

const { t } = useI18n()
const access = useProjectAccess(() => props.project)

const MODES: App.Enums.ConsentMode[] = ['opt-in', 'opt-out']
const GROUPS = ['EEA', 'UK', 'CH']

type Policy = {
  policyDefault: App.Enums.ConsentMode
  policyRegions: App.Data.RegionModeData[]
  reaskAfterRejectDays: number
  consentLifetimeDays: number
}

const fromProject = (project: App.Data.ProjectData): Policy => ({
  policyDefault: project.policyDefault,
  policyRegions: project.policyRegions.map((override) => ({ ...override })),
  reaskAfterRejectDays: project.reaskAfterRejectDays,
  consentLifetimeDays: project.consentLifetimeDays,
})

const policy = ref<Policy>(fromProject(props.project))
const dirty = computed(() => !sameJson(policy.value, fromProject(props.project)))

watch(
  () => props.project,
  (project) => {
    if (!dirty.value) policy.value = fromProject(project)
  },
  { deep: true }
)

watch(
  () => policy.value.policyDefault,
  (mode) => {
    if (mode !== 'opt-out') return
    for (const region of GROUPS) {
      const existing = policy.value.policyRegions.find((override) => override.region === region)
      if (existing) existing.mode = 'opt-in'
      else policy.value.policyRegions.push({ region, mode: 'opt-in' })
    }
  }
)

const save = useReactiveMutation('projects.updatePolicy', {
  onConflict: (error: ConflictError<App.Data.ProjectData>) => {
    if (!dirty.value) policy.value = fromProject(error.current)
  },
})

const errors = computed(() =>
  save.error.value instanceof ValidationError ? save.error.value.errors : {}
)
const fieldError = (field: string) =>
  errors.value[field]?.[0] ??
  Object.entries(errors.value).find(([key]) => key.startsWith(`${field}.`))?.[1][0]

useUnsavedChanges(() => dirty.value)

const addRegion = () => policy.value.policyRegions.push({ region: '', mode: 'opt-out' })

const submit = () =>
  save.mutate({
    id: props.project.id,
    version: props.project.version,
    ...policy.value,
    policyRegions: policy.value.policyRegions
      .map((override) => ({ ...override, region: override.region.trim().toUpperCase() }))
      .filter((override) => override.region !== ''),
  })
</script>

<template>
  <form
    class="grid gap-6"
    @submit.prevent="submit"
  >
    <div class="divide-y divide-border">
      <SettingsSection
        :title="t('projects.policy.default')"
        :description="t('projects.policy.defaultHint')"
      >
        <RadioGroup
          v-model="policy.policyDefault"
          class="grid gap-2"
          :disabled="!access.canEdit.value"
        >
          <label
            v-for="mode in MODES"
            :key="mode"
            class="flex cursor-pointer items-start gap-3 rounded-control border border-border px-3 py-2.5 has-data-[state=checked]:border-border-strong has-data-[state=checked]:bg-fill"
          >
            <RadioGroupItem
              :value="mode"
              class="mt-0.5"
            />
            <span class="grid gap-0.5">
              <span class="text-sm font-medium text-primary">{{
                t(`projects.policy.modes.${mode}`)
              }}</span>
              <span class="text-sm text-muted">{{ t(`projects.policy.modesHint.${mode}`) }}</span>
            </span>
          </label>
        </RadioGroup>
        <p
          v-if="fieldError('policyDefault')"
          class="text-xs text-destructive"
        >
          {{ fieldError('policyDefault') }}
        </p>
      </SettingsSection>

      <SettingsSection
        :title="t('projects.policy.regions')"
        :description="t('projects.policy.regionsHint')"
      >
        <p
          v-if="policy.policyRegions.length === 0"
          class="text-sm text-muted"
        >
          {{ t('projects.policy.noRegions') }}
        </p>
        <div
          v-for="(override, index) in policy.policyRegions"
          :key="index"
          class="grid grid-cols-[minmax(0,1fr)_9rem_auto] items-center gap-2"
        >
          <Input
            v-model="override.region"
            class="font-mono text-sm uppercase"
            :aria-label="t('projects.policy.region')"
            placeholder="US-CA"
            :readonly="!access.canEdit.value"
          />
          <SelectField
            v-model="override.mode"
            :name="`mode-${index}`"
            :disabled="!access.canEdit.value"
            :options="
              MODES.map((mode) => ({ value: mode, label: t(`projects.policy.modes.${mode}`) }))
            "
          />
          <Button
            v-if="access.canEdit.value"
            type="button"
            variant="ghost"
            size="icon"
            :aria-label="t('actions.remove')"
            @click="policy.policyRegions.splice(index, 1)"
          >
            <Icon name="lucide:x" />
          </Button>
        </div>
        <p
          v-if="fieldError('policyRegions')"
          class="text-xs text-destructive"
        >
          {{ fieldError('policyRegions') }}
        </p>
        <Button
          v-if="access.canEdit.value"
          type="button"
          variant="outline"
          size="sm"
          class="justify-self-start"
          @click="addRegion"
        >
          <Icon name="lucide:plus" />
          {{ t('projects.policy.addRegion') }}
        </Button>
      </SettingsSection>

      <SettingsSection
        :title="t('projects.policy.reask')"
        :description="t('projects.policy.reaskHint')"
      >
        <div class="grid max-w-48 gap-1.5">
          <Label for="policy-reask">{{ t('projects.policy.reaskLabel') }}</Label>
          <div class="relative">
            <Input
              id="policy-reask"
              :model-value="policy.reaskAfterRejectDays"
              type="number"
              min="1"
              max="3650"
              class="pr-12 tabular-nums"
              :readonly="!access.canEdit.value"
              @update:model-value="(value) => (policy.reaskAfterRejectDays = Number(value))"
            />
            <span
              class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-muted"
              >{{ t('projects.services.days') }}</span
            >
          </div>
        </div>
        <div class="grid max-w-48 gap-1.5">
          <Label for="policy-lifetime">{{ t('projects.policy.lifetimeLabel') }}</Label>
          <div class="relative">
            <Input
              id="policy-lifetime"
              :model-value="policy.consentLifetimeDays"
              type="number"
              min="1"
              max="395"
              class="pr-12 tabular-nums"
              :readonly="!access.canEdit.value"
              @update:model-value="(value) => (policy.consentLifetimeDays = Number(value))"
            />
            <span
              class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-muted"
              >{{ t('projects.services.days') }}</span
            >
          </div>
          <p
            v-if="fieldError('consentLifetimeDays')"
            class="text-xs text-destructive"
          >
            {{ fieldError('consentLifetimeDays') }}
          </p>
        </div>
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
        {{ t('projects.policy.save') }}
      </Button>
    </div>
  </form>
</template>
