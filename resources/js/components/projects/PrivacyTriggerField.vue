<script setup lang="ts">
import CrumbMark from '~/components/app/CrumbMark.vue'
import Icon from '~/components/Icon.vue'
import CodeSnippet from '~/components/projects/CodeSnippet.vue'
import { Alert } from '~/components/ui/alert'
import {
  InputGroup,
  InputGroupAddon,
  InputGroupInput,
  InputGroupText,
} from '~/components/ui/input-group'
import { Label } from '~/components/ui/label'
import { RadioGroup, RadioGroupItem } from '~/components/ui/radio-group'
import { Switch } from '~/components/ui/switch'
import { settingsIcon } from '~/lib/settings-icon'
import { settingsLink } from '~/lib/settings-link'
import { useI18n } from '~/plugins/i18n'

type Trigger = App.Data.ProjectData['settingsButton']
type Place = Exclude<NonNullable<Trigger>, 'link'>
type ButtonIcon = App.Data.ProjectData['settingsButtonIcon']
type Margin = NonNullable<App.Data.ProjectData['settingsButtonMargin']>

/**
 * How visitors get back to the cookie settings: a settings button with its
 * icon, where it sits and its margins, a link the site adds itself, or nothing. `spacing`
 * is the theme's spacing token, whose three quarters are the default
 * margins. On a TCF project the runtime shows the button bottom left when
 * the theme has none (docs/tcf.md, C14), and this says so. Without a pick the
 * button shows a cookie with TCF and the crumb mark without.
 */
const props = defineProps<{
  disabled: boolean
  tcf: boolean
  spacing: string | null
  error?: string
  marginError?: string
}>()

const trigger = defineModel<Trigger>('trigger', { required: true })
const margin = defineModel<Margin | null>('margin', { required: true })
const icon = defineModel<ButtonIcon>('icon', { required: true })

const { t } = useI18n()

const PLACES = ['bottom-left', 'bottom-right', 'edge-left', 'edge-right'] as const satisfies Place[]
const MAX = [200, 600] as const
const isPlace = (value: Trigger): value is Place => value !== null && value !== 'link'

// Where the button went last, so turning it back on or leaving the link puts it there again.
const last = ref<Place>(isPlace(trigger.value) ? trigger.value : 'bottom-left')
watch(trigger, (value) => {
  if (isPlace(value)) last.value = value
})

// Without a button nothing of it is stored, so its margins and icon go with it and come back with it.
let kept: { margin: Margin | null; icon: ButtonIcon } = { margin: null, icon: null }
const pick = (next: Trigger) => {
  if (place.value && !isPlace(next)) {
    kept = { margin: margin.value, icon: icon.value }
    margin.value = null
    icon.value = null
  } else if (!place.value && isPlace(next)) {
    margin.value = kept.margin
    icon.value = kept.icon
  }
  trigger.value = next
}

const enabled = computed({
  get: () => trigger.value !== null,
  set: (on: boolean) => pick(on ? last.value : null),
})
const form = computed({
  get: () => (trigger.value === 'link' ? 'link' : 'button'),
  set: (value: string) => pick(value === 'link' ? 'link' : last.value),
})
const place = computed(() => (isPlace(trigger.value) ? trigger.value : null))

const fallbackIcon = computed(() => settingsIcon(null, props.tcf))
const shownIcon = computed(() => settingsIcon(icon.value, props.tcf))

/** Three quarters of the spacing token in px, as the runtime places the button without margins. */
const fallback = computed(() => {
  const px = /^(\d+(?:\.\d+)?)px$/.exec(props.spacing ?? '')?.[1]
  return Math.round((px ? Number(px) : 16) * 0.75)
})
const shown = (index: 0 | 1): number => margin.value?.[index] ?? fallback.value

const setMargin = (index: 0 | 1, value: string | number) => {
  const next: Margin = [shown(0), shown(1)]
  next[index] = value === '' ? fallback.value : Math.round(Number(value))
  margin.value = next.every((side) => side === fallback.value) ? null : next
}

const snippet = computed(() => settingsLink(t('projects.theme.trigger.linkText')))

/** Where the button sits on a stand-in page: floating near a corner, or flush against an edge. */
const SPOTS: Record<Place, string> = {
  'bottom-left': 'bottom-1 left-1 rounded-[1.5px]',
  'bottom-right': 'bottom-1 right-1 rounded-[1.5px]',
  'edge-left': 'bottom-1 left-0 rounded-r-[1.5px]',
  'edge-right': 'bottom-1 right-0 rounded-l-[1.5px]',
}

const PICK =
  'flex cursor-pointer items-center gap-2.5 rounded-control p-1.5 text-left text-primary transition-colors duration-100 hover:bg-fill focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-default disabled:hover:bg-transparent aria-pressed:bg-fill aria-pressed:shadow-[inset_0_0_0_1px_var(--color-border-strong)]'
const CARD =
  'flex cursor-pointer items-start gap-3 rounded-control border border-border px-3 py-2.5 transition-colors duration-100 has-data-[state=checked]:border-border-strong has-data-[state=checked]:bg-fill'
const PAGE =
  'relative block h-8 w-11 shrink-0 overflow-hidden rounded-[3px] bg-border-strong/50 text-primary'
</script>

<template>
  <section
    class="grid gap-4 rounded-panel border border-panel-border bg-panel p-4.5"
    data-privacy-trigger
  >
    <label class="flex cursor-pointer items-start justify-between gap-4">
      <span class="grid gap-0.5">
        <span class="text-base font-semibold text-primary">{{
          t('projects.theme.trigger.title')
        }}</span>
        <span class="text-sm text-pretty text-muted">{{ t('projects.theme.trigger.hint') }}</span>
      </span>
      <Switch
        v-model="enabled"
        class="mt-1"
        :disabled="disabled"
        data-trigger-enabled
      />
    </label>

    <fieldset
      v-if="enabled"
      class="grid gap-2"
    >
      <legend class="sr-only">{{ t('projects.theme.trigger.form') }}</legend>
      <RadioGroup
        v-model="form"
        class="grid gap-2"
        :disabled="disabled"
      >
        <label
          v-for="choice in ['button', 'link'] as const"
          :key="choice"
          :class="CARD"
          :data-trigger-form="choice"
        >
          <RadioGroupItem
            :value="choice"
            class="mt-0.5"
          />
          <span class="grid flex-1 gap-0.5">
            <span class="text-sm font-medium text-primary">{{
              t(`projects.theme.trigger.forms.${choice}`)
            }}</span>
            <span class="text-sm text-pretty text-muted">{{
              t(`projects.theme.trigger.forms.${choice}Hint`)
            }}</span>
          </span>
          <span
            :class="PAGE"
            aria-hidden="true"
          >
            <span
              v-if="choice === 'button'"
              class="absolute bottom-1 left-1 size-2 rounded-[1.5px] bg-current"
            />
            <span
              v-else
              class="absolute bottom-2 left-2 h-px w-4 bg-current"
            />
          </span>
        </label>
      </RadioGroup>
    </fieldset>

    <template v-if="place">
      <fieldset class="grid gap-2">
        <legend class="sr-only">{{ t('projects.theme.trigger.icon') }}</legend>
        <p
          class="text-sm font-medium text-muted select-none"
          aria-hidden="true"
        >
          {{ t('projects.theme.trigger.icon') }}
        </p>
        <div class="grid grid-cols-2 gap-2">
          <button
            v-for="choice in ['crumb', 'cookie'] as const"
            :key="choice"
            type="button"
            :class="PICK"
            :aria-pressed="shownIcon === choice"
            :disabled="disabled"
            :data-trigger-icon="choice"
            @click="icon = choice === fallbackIcon ? null : choice"
          >
            <span
              class="grid size-8 shrink-0 place-items-center"
              aria-hidden="true"
            >
              <CrumbMark
                v-if="choice === 'crumb'"
                class="size-5.5"
              />
              <Icon
                v-else
                name="lucide:cookie"
                class="size-5.5"
              />
            </span>
            <span class="text-sm font-medium">{{
              t(`projects.theme.trigger.icons.${choice}`)
            }}</span>
          </button>
        </div>
      </fieldset>

      <fieldset class="grid gap-2">
        <legend class="sr-only">{{ t('projects.theme.trigger.place') }}</legend>
        <p
          class="text-sm font-medium text-muted select-none"
          aria-hidden="true"
        >
          {{ t('projects.theme.trigger.place') }}
        </p>
        <div class="grid grid-cols-2 gap-2">
          <button
            v-for="spot in PLACES"
            :key="spot"
            type="button"
            :class="PICK"
            :aria-pressed="place === spot"
            :disabled="disabled"
            :data-trigger-place="spot"
            @click="trigger = spot"
          >
            <span
              :class="PAGE"
              aria-hidden="true"
            >
              <span
                class="absolute size-2 bg-current"
                :class="SPOTS[spot]"
              />
            </span>
            <span class="text-sm font-medium">{{
              t(`projects.theme.trigger.places.${spot}`)
            }}</span>
          </button>
        </div>
        <p class="text-sm text-pretty text-muted">
          {{
            t(`projects.theme.trigger.placeHints.${place.startsWith('edge') ? 'edge' : 'float'}`)
          }}
        </p>
      </fieldset>

      <div class="grid grid-cols-2 gap-3">
        <div
          v-for="side in place.startsWith('edge') ? ([1] as const) : ([0, 1] as const)"
          :key="side"
          class="grid gap-1.5"
        >
          <Label :for="`trigger-margin-${side}`">{{
            t(`projects.theme.trigger.margins.${side === 0 ? 'side' : 'bottom'}`)
          }}</Label>
          <InputGroup>
            <InputGroupInput
              :id="`trigger-margin-${side}`"
              :model-value="shown(side)"
              type="number"
              min="0"
              :max="MAX[side]"
              class="tabular-nums"
              :readonly="disabled"
              @update:model-value="(value: string | number) => setMargin(side, value)"
            />
            <InputGroupAddon align="inline-end">
              <InputGroupText>px</InputGroupText>
            </InputGroupAddon>
          </InputGroup>
        </div>
      </div>
      <p
        v-if="marginError"
        class="text-sm text-destructive"
      >
        {{ marginError }}
      </p>
    </template>

    <div
      v-else
      class="grid gap-2"
      data-trigger-link
    >
      <p class="text-sm text-pretty text-muted">
        {{
          t(
            trigger === 'link'
              ? 'projects.theme.trigger.linkHint'
              : 'projects.theme.trigger.offHint'
          )
        }}
      </p>
      <CodeSnippet
        :code="snippet"
        :label="t('projects.theme.trigger.linkLabel')"
      />
      <Alert
        v-if="tcf"
        color="info"
        icon="lucide:info"
        class="text-sm text-pretty text-primary"
        data-trigger-tcf
      >
        {{ t('projects.theme.trigger.tcf') }}
      </Alert>
    </div>

    <p
      v-if="error"
      class="text-sm text-destructive"
    >
      {{ error }}
    </p>
  </section>
</template>
