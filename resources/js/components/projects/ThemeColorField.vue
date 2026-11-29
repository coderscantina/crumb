<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import {
  InputGroup,
  InputGroupAddon,
  InputGroupButton,
  InputGroupInput,
} from '~/components/ui/input-group'
import { Label } from '~/components/ui/label'
import { useI18n } from '~/plugins/i18n'

/**
 * One colour of the banner theme: a swatch that opens the colour picker,
 * the value as text, and a way back to the default. An unset colour shows a
 * split swatch, because it follows the visitor's light or dark mode.
 */
const props = defineProps<{
  id: string
  label: string
  placeholder: string
  error?: string
  readonly?: boolean
  /** The colour applies to visitors in dark mode. */
  dark?: boolean
}>()
const value = defineModel<string | null>({ required: true })

const { t } = useI18n()

const hex = computed(() => (/^#[0-9a-f]{6}$/i.test(value.value ?? '') ? value.value : null))
/** A hex value reads in monospace; "Default" and the empty field in the body font. */
const mono = computed(() => (value.value || props.placeholder).startsWith('#'))
</script>

<template>
  <div class="grid gap-1">
    <div class="grid grid-cols-[6.5rem_minmax(0,1fr)] items-center gap-2">
      <Label :for="id">{{ label }}</Label>
      <InputGroup>
        <InputGroupAddon>
          <span
            class="relative block size-5 overflow-hidden rounded-[5px] shadow-[inset_0_0_0_1px_var(--color-border-strong)]"
            :style="
              hex
                ? { backgroundColor: hex }
                : { background: 'linear-gradient(135deg, #fbfaf6 50%, #0b0b0d 50%)' }
            "
          >
            <input
              type="color"
              class="absolute inset-0 size-full cursor-pointer opacity-0 disabled:cursor-default"
              :value="hex ?? (props.dark ? '#1b1b1f' : '#ffffff')"
              :aria-label="`${label}: ${t('projects.theme.pickColor')}`"
              :disabled="readonly"
              tabindex="-1"
              @input="(event) => (value = (event.target as HTMLInputElement).value)"
            />
          </span>
        </InputGroupAddon>
        <InputGroupInput
          :id="id"
          :model-value="value ?? ''"
          :class="{ 'font-mono text-sm': mono }"
          :placeholder="placeholder"
          :readonly="readonly"
          :aria-invalid="error ? true : undefined"
          autocomplete="off"
          spellcheck="false"
          @update:model-value="(text: string | number) => (value = String(text))"
        />
        <InputGroupAddon
          v-if="!readonly"
          align="inline-end"
        >
          <InputGroupButton
            size="icon-xs"
            :class="{ invisible: !value }"
            :aria-label="`${label}: ${t('projects.theme.useDefault')}`"
            :title="t('projects.theme.useDefault')"
            :tabindex="value ? undefined : -1"
            @click="value = null"
          >
            <Icon name="lucide:x" />
          </InputGroupButton>
        </InputGroupAddon>
      </InputGroup>
    </div>
    <p
      v-if="error"
      class="text-sm text-destructive"
    >
      {{ error }}
    </p>
  </div>
</template>
