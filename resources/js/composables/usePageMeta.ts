import { computed, onScopeDispose, ref, toValue, watchEffect, type MaybeRefOrGetter } from 'vue'
import { useRoute } from 'vue-router'

import { useBrand } from '~/composables/useBrand'
import { navigationItems } from '~/lib/access-control'
import { appConfig } from '~/lib/app-config'
import { isClient } from '~/lib/env'
import { useI18n } from '~/plugins/i18n'

export interface PageMeta {
  /** Header title and, through `appConfig.titleTemplate`, the document title. */
  title: string
  /** One line under the title. Skip it rather than restating the title. */
  description?: string
}

/**
 * One page owns the header at a time, so this is a single slot rather than a
 * stack. A late unmount cannot wipe the incoming page's title: the clear only
 * fires while the leaving page is still the owner.
 */
const current = ref<PageMeta | null>(null)
let owner: symbol | null = null

/**
 * Declares what the shell header shows for this page, and sets the document
 * title. Call it once per page component, with a getter when the title depends
 * on loaded data.
 */
export function usePageMeta(source: MaybeRefOrGetter<PageMeta>): void {
  const token = Symbol('page-meta')
  const brand = useBrand()

  watchEffect(() => {
    const meta = toValue(source)
    current.value = meta
    owner = token

    // Set here, not in the header's read side: the auth pages have no header,
    // and a tab that says nothing but the brand name is a worse tab.
    if (isClient) document.title = appConfig.titleTemplate(meta.title, brand.value.name)
  })

  onScopeDispose(() => {
    if (owner !== token) return
    current.value = null
    owner = null
    if (isClient) document.title = brand.value.name
  })
}

/** The header's read side: the current title and its one-line context. */
export function useCurrentPageMeta() {
  const route = useRoute()
  const { t } = useI18n()

  const navItem = computed(() => navigationItems.find((entry) => entry.routeName === route.name))
  const navLabel = computed(() => (navItem.value ? t(navItem.value.labelKey) : null))

  const title = computed(() => current.value?.title ?? navLabel.value ?? '')

  return {
    meta: computed(() => current.value),
    title,
    description: computed(() => current.value?.description ?? null),
  }
}
