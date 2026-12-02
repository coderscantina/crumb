<script setup lang="ts">
import { useEventListener } from '@vueuse/core'

import Icon from '~/components/Icon.vue'
import { Button } from '~/components/ui/button'
import { Spinner } from '~/components/ui/spinner'
import {
  type PreviewBanner,
  previewDocument,
  type PreviewFrame,
  type PreviewLayer,
} from '~/lib/preview-frame'
import { useI18n } from '~/plugins/i18n'

import type { Config, LocaleFile } from '../../../../packages/runtime/src/contract'

/**
 * The banner as visitors see it: the runtime build that publishing ships
 * (served from /api/runtime) runs in a same-origin frame on a stand-in page
 * (`preview-frame.ts`), with the config and texts given here. A change is
 * drawn in that page at once; only another consent policy, which the loader
 * reads when it starts, loads the page again. Nothing is stored and no beacon
 * leaves. Drawing never takes the focus from the editor, or Escape from the
 * sheet it sits in.
 *
 * After each render the banner is measured for the guardrail the runtime
 * cannot keep against custom CSS: Reject all and Accept all must be visible
 * with the same size, weight and colours.
 *
 * `compact` draws the page at half size in a shorter frame with no tray
 * around it, as if the visitor's window were twice as wide, so a whole
 * banner fits a column beside another one (the publish review).
 *
 * Until the first render it shows that it is drawing. When the runtime did
 * not load or drew nothing it offers to try again.
 */
const props = defineProps<{
  config: Config
  texts: LocaleFile
  layer: PreviewLayer
  width: 'full' | 'phone'
  /** The colour scheme the stand-in page reports to the banner. Default: the admin's own. */
  scheme?: 'light' | 'dark'
  /** Half size, in a shorter frame without the tray. */
  compact?: boolean
  /** The frame's accessible name, where more than one preview is on screen. */
  label?: string
  /** The site's own link to the settings, which the page shows after the choice. */
  link?: string | null
}>()

const emit = defineEmits<{ guardrails: [problems: string[]] }>()

const { t } = useI18n()

const frame = useTemplateRef<HTMLIFrameElement>('frame')
const source = ref('')
/** Counts the page loads; each gets a frame of its own. */
const load = ref(0)
const drawn = ref(false)
const failed = ref(false)

/** What the page is drawn from, without what the preview leaves out: the TCF layers, and an experiment's random variant. */
const payload = computed(() =>
  JSON.stringify({ config: props.config, texts: props.texts }, (key, value) =>
    key === 'experiment' || key === 'tcf' ? undefined : value
  )
)
const banner = (): PreviewBanner => JSON.parse(payload.value)

let timer: ReturnType<typeof setTimeout> | undefined
const start = () => {
  clearTimeout(timer)
  drawn.value = false
  failed.value = false
  load.value++
  source.value = previewDocument(banner(), props.compact ?? false)
  timer = setTimeout(() => (failed.value = !drawn.value), 10_000)
}
onBeforeUnmount(() => clearTimeout(timer))

watch(() => JSON.stringify(props.config.policy), start, { immediate: true })

const draw = () => {
  const page = frame.value?.contentWindow as PreviewFrame | null | undefined
  if (!page?.crumbPreview) return
  const next = banner()
  // Always measured on the first layer: the others have no such pair to compare.
  page.crumbPreview(next, 'banner', null)
  const problems = measure(page.document)
  if (props.layer !== 'banner') page.crumbPreview(next, props.layer, props.link ?? null)
  failed.value = problems === null
  drawn.value ||= problems !== null
  if (problems) emit('guardrails', problems)
}

watch([payload, () => props.layer, () => props.link], () => drawn.value && draw(), {
  flush: 'post',
})

/** The last place focus was outside the frame, and whether a person pressed inside it. */
let outside: HTMLElement | null = null
let pressed = false
useEventListener(document, 'focusin', (event) => {
  pressed = false
  if (event.target instanceof HTMLElement && event.target !== frame.value) outside = event.target
})
// Focus that enters the frame without a press there was taken by the banner,
// in a browser that focuses it all the same: it goes back. Inside a sheet it goes to the sheet, whose focus trap would pull it anywhere else back.
useEventListener(window, 'blur', () =>
  setTimeout(() => {
    const active = document.activeElement
    if (!active || active !== frame.value || pressed) return
    const dialog = active.closest<HTMLElement>('[role="dialog"]')
    if (dialog) dialog.focus()
    else if (outside?.isConnected) outside.focus()
    else frame.value?.blur()
  })
)

/** Finds the banner's two main buttons in the runtime's open shadow root. */
const measure = (doc: Document): string[] | null => {
  const host = [...doc.querySelectorAll('body *, html > *')].find((element) =>
    element.shadowRoot?.querySelector('.button')
  )
  const root = host?.shadowRoot
  if (!root) return null
  const buttons = [...root.querySelectorAll<HTMLElement>('.button')]
  const find = (label: string) => buttons.find((button) => button.textContent?.trim() === label)
  const reject = find(props.texts.banner.rejectAll)
  const accept = find(props.texts.banner.acceptAll)
  if (!reject || !accept) return ['projects.theme.guardrails.missing']

  const view = doc.defaultView
  if (!view) return null
  const look = (button: HTMLElement) => {
    const style = view.getComputedStyle(button)
    const box = button.getBoundingClientRect()
    return {
      visible:
        box.width > 0 &&
        box.height > 0 &&
        style.visibility !== 'hidden' &&
        Number(style.opacity) > 0.5,
      width: box.width,
      height: box.height,
      weight: `${style.fontWeight} ${style.fontSize}`,
      colours: `${style.color} ${style.backgroundColor} ${style.borderTopColor}`,
    }
  }
  const [a, b] = [look(reject), look(accept)]
  const problems: string[] = []
  if (!a.visible || !b.visible) problems.push('projects.theme.guardrails.hidden')
  // A pixel of slack: two labels of different length round differently.
  if (Math.abs(a.width - b.width) > 1 || Math.abs(a.height - b.height) > 1)
    problems.push('projects.theme.guardrails.size')
  if (a.weight !== b.weight) problems.push('projects.theme.guardrails.weight')
  if (a.colours !== b.colours) problems.push('projects.theme.guardrails.colours')
  return problems
}

const onLoad = () =>
  frame.value?.contentWindow?.addEventListener('pointerdown', () => (pressed = true))
</script>

<template>
  <div
    class="grid justify-items-center"
    :class="!compact && 'rounded-panel border border-panel-border bg-sidebar p-3'"
  >
    <div
      class="relative overflow-hidden rounded-control border border-border bg-surface transition-[width] duration-300 motion-reduce:transition-none"
      :class="[
        width === 'phone' ? 'w-[360px] max-w-full' : 'w-full',
        compact ? 'h-[36rem] sm:h-[25rem]' : 'h-[min(34rem,70dvh)]',
      ]"
      :aria-busy="!drawn && !failed"
      data-preview
      :data-drawn="drawn"
    >
      <iframe
        :key="load"
        ref="frame"
        :srcdoc="source"
        :title="label ?? t('projects.theme.previewTitle')"
        class="absolute inset-0 size-full"
        :style="scheme ? { colorScheme: scheme } : undefined"
        @load="onLoad"
        @crumb-ready="draw"
        @crumb-failed="failed = true"
      />
      <div
        v-if="!drawn && !failed"
        class="absolute inset-0 grid place-items-center bg-surface"
      >
        <p class="flex items-center gap-2 text-sm text-muted">
          <Spinner />
          {{ t('projects.theme.previewDrawing') }}
        </p>
      </div>
      <div
        v-if="failed"
        class="absolute inset-0 flex flex-wrap content-center items-center justify-center gap-x-3 gap-y-2 bg-surface px-6 text-center"
        role="alert"
        data-preview-failed
      >
        <p class="flex items-center gap-2 text-sm text-pretty text-primary">
          <Icon
            name="lucide:triangle-alert"
            class="shrink-0 text-warning"
            aria-hidden="true"
          />
          {{ t('projects.theme.previewFailed') }}
        </p>
        <Button
          type="button"
          variant="default"
          size="sm"
          @click="start"
        >
          {{ t('errorBoundary.retry') }}
        </Button>
      </div>
    </div>
  </div>
</template>
