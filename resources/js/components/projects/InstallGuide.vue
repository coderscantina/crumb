<script setup lang="ts">
import { useLocalStorage } from '@vueuse/core'

import CodeSnippet from '~/components/projects/CodeSnippet.vue'
import StatPanel from '~/components/stats/StatPanel.vue'
import { Button } from '~/components/ui/button'
import { Tabs, TabsList, TabsTrigger } from '~/components/ui/tabs'
import { settingsLink } from '~/lib/settings-link'
import { useI18n } from '~/plugins/i18n'

/**
 * How the banner gets onto a site: the tag with where to paste it on the
 * common platforms, the element for the privacy policy page, and the markup
 * for tags the site keeps loading itself. `collapsed` starts it closed, for
 * people who mostly come for something else; the #install link opens it.
 */
const props = defineProps<{ project: App.Data.ProjectData; collapsed?: boolean }>()

const { t } = useI18n()
// Written in two parts, or the SFC parser takes it for the end of this block.
const END = '<' + '/script>'

const PLATFORMS = ['html', 'wordpress', 'shopify', 'shopware', 'react', 'webflow', 'gtm'] as const
type Platform = (typeof PLATFORMS)[number]
const STEPS: Record<Platform, number> = {
  html: 3,
  wordpress: 3,
  shopify: 3,
  shopware: 3,
  react: 3,
  webflow: 3,
  gtm: 2,
}
// Every platform's steps share one cell and only the picked one shows, so
// switching never moves what is below.

// The platform a person installs on rarely changes between their projects.
const stored = useLocalStorage<string>('crumb:install-platform', 'html')
const platform = computed<Platform>({
  get: () => PLATFORMS.find((name) => name === stored.value) ?? 'html',
  set: (name) => (stored.value = name),
})

const route = useRoute()
const open = ref(!props.collapsed || route.hash === '#install')
watch(
  () => route.hash,
  (hash) => {
    if (hash === '#install') open.value = true
  }
)
const bodyId = useId()

const tag = computed(() => `<script src="${props.project.pointerUrl}">${END}`)
const embed = '<div data-crumb-cookies></div>'
const settingsLinkCode = computed(() => settingsLink(t('projects.theme.trigger.linkText')))

const shopwareTemplate = computed(
  () => `{% sw_extends '@Storefront/storefront/layout/meta.html.twig' %}

{% block layout_head_meta_tags_charset %}
    {{ parent() }}
    ${tag.value}
{% endblock %}`
)
const reactLayout = computed(
  () => `// app/layout.tsx
<html lang="en">
  <head>
    {/* eslint-disable-next-line @next/next/no-sync-scripts */}
    <script src="${props.project.pointerUrl}" />
  </head>
  <body>
    {children}
    <iframe
      data-crumb="youtube"
      data-src="https://www.youtube-nocookie.com/embed/VIDEO"
      style={{ width: '100%', aspectRatio: '16 / 9', border: 0 }}
      suppressHydrationWarning
    />
  </body>
</html>`
)
/** The code a platform's steps refer to, below them. */
const platformCode = computed<Partial<Record<Platform, string>>>(() => ({
  shopware: shopwareTemplate.value,
  react: reactLayout.value,
}))

const marked = `<script type="text/plain" data-crumb="google-analytics" src="https://www.googletagmanager.com/gtag/js?id=G-XXXX">${END}\n<iframe data-crumb="youtube" data-src="https://www.youtube-nocookie.com/embed/VIDEO" style="width:100%;aspect-ratio:16/9;border:0"></iframe>`
</script>

<template>
  <StatPanel
    :title="t('projects.install.title')"
    :meta="open ? undefined : t('projects.install.collapsed')"
    :class="{ 'pb-0 [&>div]:pb-0': !open }"
  >
    <template
      v-if="collapsed"
      #actions
    >
      <Button
        variant="default"
        size="sm"
        :aria-expanded="open"
        :aria-controls="bodyId"
        data-install-toggle
        @click="open = !open"
      >
        {{ open ? t('projects.install.hide') : t('projects.install.show') }}
      </Button>
    </template>
    <div
      v-if="open"
      :id="bodyId"
      class="grid gap-6"
    >
      <div class="grid gap-3">
        <div class="grid gap-1">
          <h3 class="font-medium text-primary">{{ t('projects.install.tag') }}</h3>
          <p class="text-sm text-muted">{{ t('projects.embed.hint') }}</p>
        </div>
        <CodeSnippet
          :code="tag"
          :label="t('projects.install.tag')"
        />
        <Tabs
          v-model="platform"
          class="min-w-0"
        >
          <TabsList :aria-label="t('projects.install.platform')">
            <TabsTrigger
              v-for="name in PLATFORMS"
              :key="name"
              :value="name"
            >
              {{ t(`projects.install.platforms.${name}.name`) }}
            </TabsTrigger>
          </TabsList>
        </Tabs>
        <div class="grid grid-cols-1">
          <div
            v-for="name in PLATFORMS"
            :key="name"
            class="col-start-1 row-start-1 grid min-w-0 content-start gap-3"
            :class="{ invisible: name !== platform }"
            :aria-hidden="name !== platform"
            :data-platform="name"
          >
            <ol class="grid list-decimal gap-1.5 pl-5 text-primary marker:text-muted">
              <li
                v-for="step in STEPS[name]"
                :key="step"
                class="pl-1 text-pretty wrap-anywhere"
              >
                {{ t(`projects.install.platforms.${name}.step${step}`) }}
              </li>
            </ol>
            <CodeSnippet
              v-if="platformCode[name]"
              :code="platformCode[name]"
              :label="t(`projects.install.platforms.${name}.code`)"
            />
          </div>
        </div>
      </div>

      <div class="grid gap-3 border-t border-border pt-5">
        <div class="grid gap-1">
          <h3 class="font-medium text-primary">{{ t('projects.cookieEmbed.title') }}</h3>
          <p class="text-sm text-pretty text-muted">{{ t('projects.cookieEmbed.hint') }}</p>
        </div>
        <CodeSnippet
          :code="embed"
          :label="t('projects.cookieEmbed.title')"
        />
      </div>

      <div
        class="grid gap-3 border-t border-border pt-5"
        data-install-settings-link
      >
        <div class="grid gap-1">
          <h3 class="font-medium text-primary">{{ t('projects.theme.trigger.linkLabel') }}</h3>
          <p class="text-sm text-pretty text-muted">{{ t('projects.install.settingsLinkHint') }}</p>
        </div>
        <CodeSnippet
          :code="settingsLinkCode"
          :label="t('projects.theme.trigger.linkLabel')"
        />
      </div>

      <div class="grid gap-3 border-t border-border pt-5">
        <div class="grid gap-1">
          <h3 class="font-medium text-primary">{{ t('projects.install.quietTitle') }}</h3>
          <p class="text-sm text-pretty text-muted">{{ t('projects.install.quietHint') }}</p>
        </div>
        <CodeSnippet
          code="<body data-crumb-quiet>"
          :label="t('projects.install.quietTitle')"
        />
      </div>

      <details class="group border-t border-border pt-4">
        <summary
          class="flex cursor-pointer list-none items-center justify-between gap-3 rounded-sm font-medium text-primary select-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring [&::-webkit-details-marker]:hidden"
        >
          {{ t('projects.embed.markup') }}
          <span
            class="text-sm font-normal text-muted group-open:hidden"
            aria-hidden="true"
            >{{ t('projects.install.show') }}</span
          >
        </summary>
        <div class="mt-3 grid gap-3">
          <p class="text-sm text-pretty text-muted">{{ t('projects.install.markupHint') }}</p>
          <CodeSnippet
            :code="marked"
            :label="t('projects.embed.markup')"
          />
        </div>
      </details>
    </div>
  </StatPanel>
</template>
