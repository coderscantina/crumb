<script setup lang="ts">
import { useEventListener } from '@vueuse/core'

import Icon from '~/components/Icon.vue'
import { Button } from '~/components/ui/button'
import { Spinner } from '~/components/ui/spinner'
import { useI18n } from '~/plugins/i18n'

import type { Config, LocaleFile } from '../../../../packages/runtime/src/contract'

/**
 * The banner as visitors see it: the runtime build that publishing ships
 * (served from /api/runtime) runs in a same-origin frame, on a stand-in
 * page, with the config and texts given here. Nothing is stored and no
 * beacon leaves: the frame clears the consent cookie first and stubs
 * sendBeacon, the locale fetch and the region lookup. Focus the banner
 * takes by itself is given back, so the preview never takes it from the
 * editor, or Escape from the sheet it sits in.
 *
 * After each render the frame is measured for the guardrail the runtime
 * cannot keep against custom CSS: Reject all and Accept all must be visible
 * with the same size, weight and colours.
 *
 * `compact` draws the page at half size in a shorter frame with no tray
 * around it, as if the visitor's window were twice as wide, so a whole
 * banner fits a column beside another one (the publish review).
 *
 * Until the first render it shows that it is drawing. A render that fails
 * (the runtime did not load or drew nothing) keeps the last good one in
 * front and offers to try again.
 */
const props = defineProps<{
  config: Config
  texts: LocaleFile
  layer: 'banner' | 'settings'
  width: 'full' | 'phone'
  /** The colour scheme the stand-in page reports to the banner. Default: the admin's own. */
  scheme?: 'light' | 'dark'
  /** Half size, in a shorter frame without the tray. */
  compact?: boolean
  /** The frame's accessible name, where more than one preview is on screen. */
  label?: string
}>()

const emit = defineEmits<{ guardrails: [problems: string[]] }>()

const { t } = useI18n()
// Written in two parts, or the SFC parser takes it for the end of this block.
const END = '<' + '/script>'

/**
 * Two frames, one in front. A change loads the banner into the one behind,
 * and the two swap once it has drawn, so the preview never flashes empty.
 */
const frames = ref<HTMLIFrameElement[]>([])
const sources = ref(['', ''])
const front = ref(0)
const drawn = ref(false)
const failed = ref(false)
let run = 0

const html = (payload: { config: Config; texts: LocaleFile; settings: boolean }) => {
  // `<` escaped so nothing in a text can end the script element early. The
  // preview shows the banner it is given, never a random experiment variant.
  const data = JSON.stringify(payload, (key, value) =>
    key === 'experiment' ? undefined : value
  ).replace(/</g, '\\u003c')
  const loader = new URL('/api/runtime/loader.js', location.origin).href
  return `<!doctype html><html lang="${payload.texts.locale}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<style>:root{color-scheme:light dark}body{margin:0;font:15px/1.6 system-ui,sans-serif;background:light-dark(#f4f4f6,#121215);color:light-dark(#3a3a40,#b9b9c0)}
main{max-width:720px;margin:0 auto;padding:40px 24px;display:grid;gap:16px}${props.compact ? 'html{zoom:.5}' : ''}i{display:block;height:12px;border-radius:6px;background:light-dark(#dcdce2,#2a2a30)}i:nth-child(1){height:28px;width:60%}i:nth-child(3n){width:85%}</style>
<script>(function(){var p=${data};
try{document.cookie='crumb=; max-age=0; path=/';localStorage.removeItem('crumb')}catch(e){}
navigator.sendBeacon=function(){return true};
var f=self.fetch.bind(self);self.fetch=function(u,o){u=String(u);
if(u.indexOf(p.config.locales.base)===0)return Promise.resolve(new Response(JSON.stringify(p.texts),{headers:{'content-type':'application/json'}}));
if(u===p.config.endpoint+'/region')return Promise.resolve(new Response('{"region":null}',{headers:{'content-type':'application/json'}}));
return f(u,o)};
self.crumbConfig=p.config;
if(p.settings)addEventListener('DOMContentLoaded',function(){var n=0,w=setInterval(function(){if(self.crumb){clearInterval(w);self.crumb.open()}else if(++n>50)clearInterval(w)},40)})})()${END}
<script src="${loader}" onerror="document.documentElement.dataset.failed=''">${END}</head><body><main aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i></main></body></html>`
}

let timer: ReturnType<typeof setTimeout> | undefined

const render = () => {
  sources.value[1 - front.value] = html({
    config: props.config,
    texts: props.texts,
    settings: props.layer === 'settings',
  })
}

watch(
  () => [props.config, props.texts, props.layer] as const,
  () => {
    clearTimeout(timer)
    // Typing in a colour field should not restart the banner on every key.
    timer = setTimeout(render, drawn.value ? 250 : 0)
  },
  { immediate: true, deep: true }
)

/** Renders the same banner again; the frame behind is emptied first, or the same srcdoc would not reload. */
const retry = async () => {
  failed.value = false
  sources.value[1 - front.value] = ''
  await nextTick()
  render()
}

onBeforeUnmount(() => clearTimeout(timer))

const ours = (element: Element | null): element is HTMLIFrameElement =>
  element instanceof HTMLIFrameElement && frames.value.includes(element)

/** The last place focus was outside the frames, and whether a person pressed inside one. */
let outside: HTMLElement | null = null
let pressed = false
useEventListener(document, 'focusin', (event) => {
  pressed = false
  if (event.target instanceof HTMLElement && !ours(event.target)) outside = event.target
})
// Focus that enters a frame without a press there was taken by the banner
// (the modal layout takes it as it opens): it goes back. Inside a sheet it
// goes to the sheet, whose focus trap would pull it anywhere else back.
useEventListener(window, 'blur', () =>
  setTimeout(() => {
    const active = document.activeElement
    if (!ours(active) || pressed) return
    const dialog = active.closest<HTMLElement>('[role="dialog"]')
    if (dialog) dialog.focus()
    else if (outside?.isConnected) outside.focus()
    else active.blur()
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
  if (!reject || !accept)
    return props.layer === 'banner' ? ['projects.theme.guardrails.missing'] : []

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

const onLoad = (index: number) => {
  // The front frame only reloads when it is emptied; the one behind carries the change.
  if (index === front.value || sources.value[index] === '') return
  frames.value[index]?.contentWindow?.addEventListener('pointerdown', () => (pressed = true))
  const current = ++run
  let tries = 0
  const poll = () => {
    if (current !== run) return
    const doc = frames.value[index]?.contentDocument
    const broken = doc?.documentElement.dataset.failed !== undefined
    const problems = doc && !broken ? measure(doc) : null
    if (problems === null && !broken && ++tries < 40) {
      setTimeout(poll, 100)
      return
    }
    if (problems === null) {
      // Nothing drew: the banner in front stays, the failure is said.
      failed.value = true
      return
    }
    emit('guardrails', problems)
    failed.value = false
    front.value = index
    drawn.value = true
  }
  // The banner fades in; measure once it settled.
  setTimeout(poll, 350)
}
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
        v-for="index in [0, 1]"
        :key="index"
        ref="frames"
        :srcdoc="sources[index]"
        :title="label ?? t('projects.theme.previewTitle')"
        class="absolute inset-0 size-full"
        :class="index === front ? '' : 'invisible'"
        :style="scheme ? { colorScheme: scheme } : undefined"
        :aria-hidden="index !== front"
        :tabindex="index === front ? undefined : -1"
        @load="onLoad(index)"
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
        class="absolute flex flex-wrap items-center justify-center gap-x-3 gap-y-2 text-center"
        :class="
          drawn
            ? 'inset-x-2 bottom-2 rounded-control border border-popover-border bg-popover px-3 py-2 shadow-soft-lg'
            : 'inset-0 content-center bg-surface px-6'
        "
        role="alert"
        data-preview-failed
      >
        <p class="flex items-center gap-2 text-sm text-pretty text-primary">
          <Icon
            name="lucide:triangle-alert"
            class="shrink-0 text-warning"
            aria-hidden="true"
          />
          {{ drawn ? t('projects.theme.previewStale') : t('projects.theme.previewFailed') }}
        </p>
        <Button
          type="button"
          variant="default"
          size="sm"
          @click="retry"
        >
          {{ t('errorBoundary.retry') }}
        </Button>
      </div>
    </div>
  </div>
</template>
