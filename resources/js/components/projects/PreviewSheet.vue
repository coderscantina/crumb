<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import PreviewPanel from '~/components/projects/PreviewPanel.vue'
import { Button } from '~/components/ui/button'
import { Sheet, SheetContent, SheetTitle } from '~/components/ui/sheet'
import type { PreviewLayer } from '~/lib/preview-frame'
import { useI18n } from '~/plugins/i18n'

import type { Config, LocaleFile } from '../../../../packages/runtime/src/contract'

/**
 * A "Preview" button that opens the banner preview in a sheet from the
 * bottom. Editors put it in their save bar below 1280 px, where the preview
 * is not beside the form, so it stays one tap away while editing. The banner
 * draws only while the sheet is open.
 */
defineOptions({ inheritAttrs: false })
defineProps<{
  config: Config | null
  texts: LocaleFile | null
  error?: boolean
  locales?: string[]
  wayBack?: 'button' | 'link' | 'none'
}>()
const locale = defineModel<string>('locale')
const layer = defineModel<PreviewLayer>('layer', { default: 'banner' })
const emit = defineEmits<{ guardrails: [problems: string[]]; retry: [] }>()

const { t } = useI18n()
const open = ref(false)

/** Focus starts on the sheet, not inside the banner's frame, where Escape would never reach it. */
const focusSheet = (event: Event) => {
  event.preventDefault()
  if (event.target instanceof HTMLElement) event.target.focus()
}
</script>

<template>
  <Button
    type="button"
    variant="ghost"
    v-bind="$attrs"
    data-preview-open
    @click="open = true"
  >
    <Icon name="lucide:eye" />
    <span class="max-sm:sr-only">{{ t('projects.theme.preview') }}</span>
  </Button>
  <Sheet v-model:open="open">
    <SheetContent
      side="bottom"
      class="grid max-h-[92dvh] gap-3 overflow-y-auto rounded-t-panel px-3 pt-4 pb-[calc(env(safe-area-inset-bottom)+0.75rem)]"
      data-preview-sheet
      @open-auto-focus="focusSheet"
    >
      <SheetTitle class="pr-10 text-base font-semibold text-primary">
        {{ t('projects.theme.previewTitle') }}
      </SheetTitle>
      <PreviewPanel
        v-model:locale="locale"
        v-model:layer="layer"
        :config="config"
        :texts="texts"
        :error="error"
        :locales="locales"
        :way-back="wayBack"
        @guardrails="(problems) => emit('guardrails', problems)"
        @retry="emit('retry')"
      />
    </SheetContent>
  </Sheet>
</template>
