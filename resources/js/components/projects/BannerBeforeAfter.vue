<script setup lang="ts">
import BannerPreview from '~/components/projects/BannerPreview.vue'
import { Skeleton } from '~/components/ui/skeleton'
import { useColorMode } from '~/composables/useColorMode'
import { useI18n } from '~/plugins/i18n'

/**
 * The live banner beside the proposed one, both drawn by the runtime that
 * publishing ships, at half size so a whole banner fits each column. A first
 * publish has no live side and shows the proposed banner alone. Stacked on a
 * phone, live first.
 */
const props = defineProps<{
  live: App.Data.PreviewBannerData | null
  /** `null` while it loads. */
  proposed: App.Data.PreviewBannerData | null
  liveVersion: number | null
  nextVersion: number
}>()

const { t } = useI18n()
const { isDark } = useColorMode()

const scheme = computed(() => (isDark.value ? 'dark' : 'light'))
const sides = computed(() => [
  ...(props.liveVersion === null
    ? []
    : [
        {
          key: 'live',
          caption: t('projects.review.banner.live', { version: props.liveVersion }),
          banner: props.live,
        },
      ]),
  {
    key: 'proposed',
    caption:
      props.liveVersion === null
        ? t('projects.review.first.title')
        : t('projects.review.banner.proposed', { version: props.nextVersion }),
    banner: props.proposed,
  },
])
</script>

<template>
  <div
    class="grid gap-x-4 gap-y-5"
    :class="sides.length > 1 && 'sm:grid-cols-2'"
    role="group"
    :aria-label="t('projects.review.banner.label')"
    data-before-after
  >
    <figure
      v-for="side in sides"
      :key="side.key"
      class="grid min-w-0 content-start gap-2"
      :data-banner-side="side.key"
    >
      <figcaption
        class="text-sm select-none"
        :class="side.key === 'live' ? 'text-muted' : 'font-medium text-primary'"
      >
        {{ side.caption }}
      </figcaption>
      <BannerPreview
        v-if="side.banner"
        :config="side.banner.config"
        :texts="side.banner.texts"
        layer="banner"
        width="full"
        :scheme="scheme"
        :label="side.caption"
        compact
      />
      <Skeleton
        v-else
        class="h-[36rem] w-full sm:h-[25rem]"
      />
    </figure>
  </div>
</template>
