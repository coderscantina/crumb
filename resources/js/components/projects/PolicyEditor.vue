<script setup lang="ts">
import { type ConflictError, ValidationError } from '@kit/reactive-vue'

import Icon from '~/components/Icon.vue'
import EditorBar from '~/components/projects/EditorBar.vue'
import StatPanel from '~/components/stats/StatPanel.vue'
import { Button } from '~/components/ui/button'
import { ComboboxField, SelectField } from '~/components/ui/form'
import {
  InputGroup,
  InputGroupAddon,
  InputGroupInput,
  InputGroupText,
} from '~/components/ui/input-group'
import { Label } from '~/components/ui/label'
import { RadioGroup, RadioGroupItem } from '~/components/ui/radio-group'
import { useProjectAccess } from '~/composables/useProjectAccess'
import { useUnsavedChanges } from '~/composables/useUnsavedChanges'
import { projectRoute } from '~/lib/project-routes'
import { useReactiveForm, useReactiveMutation, useReactiveQuery } from '~/lib/reactive'
import { OPT_IN_GROUPS, optInOnly, optOutRegions, regionName } from '~/lib/regions'
import { sameJson } from '~/lib/same-json'
import { useI18n } from '~/plugins/i18n'

/**
 * The consent policy: how the banner asks where no rule applies, the
 * regions that are asked the other way, how long a reject and an accept
 * hold, and how Google tags run (Consent Mode, 0023). The EEA, the UK and
 * Switzerland stay opt-in (decision 0006): with opt-out as the default they
 * are listed as fixed rules, and the server refuses opt-out there. The
 * summary says what a visitor of each region gets.
 */
const props = defineProps<{ project: App.Data.ProjectData }>()

const { t, locale } = useI18n()
const access = useProjectAccess(() => props.project)

const MODES: App.Enums.ConsentMode[] = ['opt-in', 'opt-out']
const GOOGLE_MODES: App.Enums.GoogleConsentMode[] = ['basic', 'advanced']
type Rule = App.Data.RegionModeData

/**
 * The re-ask after an accept in months, 6 to 13 (0023). Stored as days;
 * 12 months is the default and stored as null.
 */
const ACCEPT_MONTHS = [6, 7, 8, 9, 10, 11, 12, 13] as const
const DEFAULT_ACCEPT_MONTHS = 12
const monthsToDays = (months: number) => Math.round((months * 365.25) / 12)
const daysToMonths = (days: number | null) =>
  days === null ? DEFAULT_ACCEPT_MONTHS : Math.round((days * 12) / 365.25)

const form = useReactiveForm(() => props.project, {
  fields: [
    'policyDefault',
    'policyRegions',
    'reaskAfterRejectDays',
    'reaskAfterAcceptDays',
    'consentMode',
  ],
  equals: sameJson,
})
const policy = form.fields

const services = useReactiveQuery('projects.services', () => ({ projectId: props.project.id }))
const tcfSettings = useReactiveQuery('tcfSettings.show', () => ({ projectId: props.project.id }))
const usesTcf = computed(
  () => tcfSettings.data.value?.enabled === true && tcfSettings.data.value.cmpId !== null
)

const acceptMonths = computed({
  get: () => String(daysToMonths(policy.reaskAfterAcceptDays)),
  set: (value: string) => {
    const months = Number(value)
    policy.reaskAfterAcceptDays = months === DEFAULT_ACCEPT_MONTHS ? null : monthsToDays(months)
  },
})
const acceptOptions = computed(() =>
  ACCEPT_MONTHS.map((months) => ({
    value: String(months),
    label:
      months === DEFAULT_ACCEPT_MONTHS
        ? t('projects.policy.acceptDefault', { count: months })
        : t('projects.policy.months', { count: months }),
  }))
)

const groupNames = computed(() =>
  Object.fromEntries(OPT_IN_GROUPS.map((group) => [group, t(`projects.policy.groups.${group}`)]))
)
const nameOf = (region: string) => regionName(region, locale.value, groupNames.value)

/** With opt-out as the default the three opt-in groups are rules of their own, and stay. */
const withRequired = (mode: App.Enums.ConsentMode, rules: Rule[]): Rule[] =>
  mode === 'opt-out'
    ? [
        ...OPT_IN_GROUPS.map((region) => ({ region, mode: 'opt-in' as const })),
        ...rules.filter((rule) => !OPT_IN_GROUPS.some((group) => group === rule.region)),
      ]
    : rules

const setDefault = (mode: App.Enums.ConsentMode) => {
  policy.policyDefault = mode
  policy.policyRegions = withRequired(
    mode,
    // Back on opt-in the three groups need no rule of their own.
    policy.policyRegions.filter((rule) => !OPT_IN_GROUPS.some((group) => group === rule.region))
  )
}

const locked = (rule: Rule) => policy.policyDefault === 'opt-out' && optInOnly(rule.region)

const setMode = (region: string, mode: App.Enums.ConsentMode) => {
  policy.policyRegions = policy.policyRegions.map((rule) =>
    rule.region === region ? { ...rule, mode } : rule
  )
}
const remove = (region: string) => {
  policy.policyRegions = policy.policyRegions.filter((rule) => rule.region !== region)
}

// Empty, not undefined: the shared combobox prints an undefined value as text.
const adding = ref('')
const candidates = computed(() => {
  const taken = new Set(policy.policyRegions.map((rule) => rule.region))
  return optOutRegions(locale.value).filter((option) => !taken.has(option.value))
})
const add = (region: string | undefined) => {
  if (!region) return
  // A rule is there to differ from the default.
  const mode = policy.policyDefault === 'opt-in' ? 'opt-out' : 'opt-in'
  policy.policyRegions = [...policy.policyRegions, { region, mode }]
  void nextTick(() => (adding.value = ''))
}

const preselected = computed(() =>
  (services.data.value?.categories ?? [])
    .filter((category) => category.preselected && category.key !== 'necessary')
    .map((category) => category.name ?? t(`projects.categories.${category.key}`))
)

/**
 * What a visitor gets, region by region: the rules, everywhere else, and no region signal.
 * A TCF project publishes opt-in everywhere, whatever the rules say.
 */
const summary = computed(() => {
  const row = (where: string, mode: App.Enums.ConsentMode, key: string) => ({
    key,
    where,
    mode,
    before:
      mode === 'opt-in'
        ? t('projects.policy.summary.beforeOptIn')
        : preselected.value.length > 0
          ? t('projects.policy.summary.beforeOptOut', { categories: preselected.value.join(', ') })
          : t('projects.policy.summary.beforeOptOutNone'),
    banner: t(`projects.policy.summary.banner.${mode}`),
  })

  if (usesTcf.value) return [row(t('projects.policy.summary.everywhere'), 'opt-in', 'default')]

  return [
    ...policy.policyRegions
      .filter((rule) => rule.region !== '' && rule.mode !== policy.policyDefault)
      .map((rule) => row(nameOf(rule.region), rule.mode, rule.region)),
    row(
      policy.policyRegions.some((rule) => rule.mode !== policy.policyDefault)
        ? t('projects.policy.summary.elsewhere')
        : t('projects.policy.summary.everywhere'),
      policy.policyDefault,
      'default'
    ),
    ...(policy.policyDefault === 'opt-out'
      ? [row(t('projects.policy.summary.unknown'), 'opt-in' as const, 'unknown')]
      : []),
  ]
})

const save = useReactiveMutation('projects.updatePolicy', {
  onSuccess: (project) => form.apply(project),
  onConflict: (error: ConflictError<App.Data.ProjectData>) => form.apply(error.current),
})

const errors = computed(() =>
  save.error.value instanceof ValidationError ? save.error.value.errors : {}
)
const fieldError = (field: string) =>
  errors.value[field]?.[0] ??
  Object.entries(errors.value).find(([key]) => key.startsWith(`${field}.`))?.[1][0]

useUnsavedChanges(() => form.isDirty.value)

const submit = () => {
  if (!form.base.value) return
  save.mutate({
    id: props.project.id,
    version: form.base.value.version,
    policyDefault: policy.policyDefault,
    // A rule that says what the default says is no rule.
    policyRegions: policy.policyRegions.filter(
      (rule) => rule.mode !== policy.policyDefault || locked(rule)
    ),
    reaskAfterRejectDays: Number(policy.reaskAfterRejectDays),
    reaskAfterAcceptDays: policy.reaskAfterAcceptDays,
    consentMode: policy.consentMode,
  })
}
</script>

<template>
  <form
    class="grid gap-3 lg:grid-cols-2 lg:items-start"
    @submit.prevent="submit"
  >
    <div class="grid content-start gap-3">
      <StatPanel :title="t('projects.policy.default')">
        <div class="grid gap-3">
          <p class="text-sm text-pretty text-muted">{{ t('projects.policy.defaultHint') }}</p>
          <RadioGroup
            :model-value="policy.policyDefault"
            class="grid gap-2"
            :disabled="!access.canEdit.value"
            @update:model-value="(mode) => setDefault(mode as App.Enums.ConsentMode)"
          >
            <label
              v-for="mode in MODES"
              :key="mode"
              class="flex cursor-pointer items-start gap-3 rounded-control px-3 py-3 shadow-[inset_0_0_0_1px_var(--color-border)] transition-colors duration-100 hover:bg-fill has-data-[state=checked]:bg-fill has-data-[state=checked]:shadow-[inset_0_0_0_1px_var(--color-border-strong)]"
              :data-mode="mode"
            >
              <RadioGroupItem
                :value="mode"
                class="mt-1"
              />
              <span class="grid gap-1">
                <span class="font-medium text-primary">
                  {{ t(`projects.policy.modeTitles.${mode}`) }}
                  <span class="font-normal text-muted"
                    >· {{ t(`projects.policy.modes.${mode}`) }}</span
                  >
                </span>
                <span class="text-sm text-pretty text-muted">{{
                  t(`projects.policy.modesHint.${mode}`)
                }}</span>
              </span>
            </label>
          </RadioGroup>
          <p
            v-if="fieldError('policyDefault')"
            class="text-sm text-destructive"
          >
            {{ fieldError('policyDefault') }}
          </p>
        </div>
      </StatPanel>

      <StatPanel :title="t('projects.policy.regions')">
        <div class="grid gap-3">
          <p class="text-sm text-pretty text-muted">{{ t('projects.policy.regionsHint') }}</p>
          <ul
            v-if="policy.policyRegions.length > 0"
            class="grid gap-2"
          >
            <li
              v-for="rule in policy.policyRegions"
              :key="rule.region"
              class="grid grid-cols-[minmax(0,1fr)_8.5rem_2.25rem] items-center gap-2"
              :data-region="rule.region"
            >
              <span class="grid min-w-0">
                <span class="truncate font-medium text-primary">{{ nameOf(rule.region) }}</span>
                <span
                  v-if="nameOf(rule.region) !== rule.region"
                  class="font-mono text-xs text-muted"
                  >{{ rule.region }}</span
                >
              </span>
              <template v-if="locked(rule)">
                <span class="text-sm text-muted">{{ t('projects.policy.modes.opt-in') }}</span>
                <Icon
                  name="lucide:lock"
                  class="justify-self-center text-muted"
                  :aria-label="t('projects.policy.locked')"
                  :title="t('projects.policy.locked')"
                />
              </template>
              <template v-else>
                <label
                  :for="`policy-mode-${rule.region}`"
                  class="sr-only"
                  >{{ nameOf(rule.region) }}</label
                >
                <SelectField
                  :id="`policy-mode-${rule.region}`"
                  :model-value="rule.mode"
                  :name="`mode-${rule.region}`"
                  :disabled="!access.canEdit.value || optInOnly(rule.region)"
                  :options="
                    MODES.map((mode) => ({
                      value: mode,
                      label: t(`projects.policy.modes.${mode}`),
                    }))
                  "
                  @update:model-value="(mode) => setMode(rule.region, mode)"
                />
                <Button
                  v-if="access.canEdit.value"
                  type="button"
                  variant="ghost"
                  size="icon"
                  :aria-label="`${t('actions.remove')}: ${nameOf(rule.region)}`"
                  @click="remove(rule.region)"
                >
                  <Icon name="lucide:x" />
                </Button>
              </template>
            </li>
          </ul>
          <p
            v-if="fieldError('policyRegions')"
            class="text-sm text-destructive"
          >
            {{ fieldError('policyRegions') }}
          </p>
          <label
            v-if="access.canEdit.value"
            for="policy-add-region"
            class="sr-only"
            >{{ t('projects.policy.addRegion') }}</label
          >
          <ComboboxField
            v-if="access.canEdit.value"
            id="policy-add-region"
            v-model="adding"
            name="add-region"
            searchable
            placeholder="projects.policy.addRegion"
            empty-text="projects.policy.noRegionMatch"
            :options="candidates"
            @update:model-value="(region) => add(Array.isArray(region) ? region[0] : region)"
          />
        </div>
      </StatPanel>

      <StatPanel :title="t('projects.policy.reask')">
        <div class="grid gap-3">
          <p class="text-sm text-pretty text-muted">{{ t('projects.policy.reaskHint') }}</p>
          <div class="grid max-w-44 gap-1.5">
            <Label for="policy-reask">{{ t('projects.policy.reaskLabel') }}</Label>
            <InputGroup>
              <InputGroupInput
                id="policy-reask"
                :model-value="policy.reaskAfterRejectDays"
                type="number"
                min="1"
                max="3650"
                class="tabular-nums"
                :readonly="!access.canEdit.value"
                @update:model-value="
                  (value: string | number) => (policy.reaskAfterRejectDays = Number(value))
                "
              />
              <InputGroupAddon align="inline-end">
                <InputGroupText>{{ t('projects.services.days') }}</InputGroupText>
              </InputGroupAddon>
            </InputGroup>
          </div>
          <p
            v-if="fieldError('reaskAfterRejectDays')"
            class="text-sm text-destructive"
          >
            {{ fieldError('reaskAfterRejectDays') }}
          </p>
          <div
            class="grid gap-1.5 border-t border-border pt-4"
            data-policy-accept
          >
            <div class="max-w-56">
              <SelectField
                id="policy-reask-accept"
                v-model="acceptMonths"
                name="reaskAfterAcceptDays"
                :label="t('projects.policy.acceptLabel')"
                :disabled="!access.canEdit.value"
                :options="acceptOptions"
                :error="fieldError('reaskAfterAcceptDays')"
              />
            </div>
            <p class="text-sm text-pretty text-muted">{{ t('projects.policy.acceptHint') }}</p>
            <p
              v-if="usesTcf"
              class="flex items-start gap-2.5 text-sm text-pretty text-primary"
              data-policy-accept-tcf
            >
              <Icon
                name="lucide:info"
                class="mt-0.5 shrink-0 text-muted"
                aria-hidden="true"
              />
              {{ t('projects.policy.acceptTcf') }}
            </p>
          </div>
        </div>
      </StatPanel>

      <StatPanel
        :title="t('projects.policy.consentMode.title')"
        data-policy-consent-mode
      >
        <div class="grid gap-3">
          <p class="text-sm text-pretty text-muted">{{ t('projects.policy.consentMode.hint') }}</p>
          <RadioGroup
            v-model="policy.consentMode"
            class="grid gap-2"
            :disabled="!access.canEdit.value"
          >
            <label
              v-for="mode in GOOGLE_MODES"
              :key="mode"
              class="flex cursor-pointer items-start gap-3 rounded-control px-3 py-3 shadow-[inset_0_0_0_1px_var(--color-border)] transition-colors duration-100 hover:bg-fill has-data-[state=checked]:bg-fill has-data-[state=checked]:shadow-[inset_0_0_0_1px_var(--color-border-strong)]"
              :data-consent-mode="mode"
            >
              <RadioGroupItem
                :value="mode"
                class="mt-1"
              />
              <span class="grid gap-1">
                <span class="font-medium text-primary">{{
                  t(`projects.policy.consentMode.${mode}`)
                }}</span>
                <span class="text-sm text-pretty text-muted">{{
                  t(`projects.policy.consentMode.${mode}Hint`)
                }}</span>
              </span>
            </label>
          </RadioGroup>
          <p
            v-if="fieldError('consentMode')"
            class="text-sm text-destructive"
          >
            {{ fieldError('consentMode') }}
          </p>
        </div>
      </StatPanel>

      <EditorBar
        v-if="access.canEdit.value"
        :dirty="form.isDirty.value"
        :saving="save.isPending.value"
        :conflicts="form.conflicts.value.length"
        :label="t('projects.policy.save')"
        @save="submit"
        @reset="form.reset()"
      />
    </div>

    <StatPanel
      :title="t('projects.policy.summary.title')"
      class="max-lg:order-last lg:sticky lg:top-shell-gutter"
      data-policy-summary
    >
      <ul class="-my-3 divide-y divide-border/60">
        <li
          v-for="row in summary"
          :key="row.key"
          class="grid gap-1.5 py-3"
          :data-summary="row.key"
        >
          <p class="flex flex-wrap items-baseline justify-between gap-x-3">
            <span class="font-semibold text-primary">{{ row.where }}</span>
            <span class="text-sm text-muted">{{
              t(`projects.policy.modeTitles.${row.mode}`)
            }}</span>
          </p>
          <p class="flex items-start gap-2.5 text-sm text-pretty text-primary">
            <Icon
              name="lucide:hourglass"
              class="mt-0.5 shrink-0 text-muted"
              aria-hidden="true"
            />
            {{ row.before }}
          </p>
          <p class="flex items-start gap-2.5 text-sm text-pretty text-primary">
            <Icon
              name="lucide:message-square"
              class="mt-0.5 shrink-0 text-muted"
              aria-hidden="true"
            />
            {{ row.banner }}
          </p>
        </li>
      </ul>
      <p
        v-if="
          policy.policyDefault === 'opt-out' ||
          policy.policyRegions.some((rule) => rule.mode === 'opt-out')
        "
        class="mt-5 border-t border-border pt-4 text-sm text-pretty text-muted"
      >
        {{ t('projects.policy.summary.preselectHint') }}
        <RouterLink
          :to="projectRoute(project.id, 'services')"
          class="font-medium text-primary underline underline-offset-4"
          >{{ t('projects.sections.services') }}</RouterLink
        >
      </p>
    </StatPanel>
  </form>
</template>
