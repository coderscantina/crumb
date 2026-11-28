import { computed, ref, watch } from 'vue'

import { useAuth } from '~/composables/useAuth'
import { isClient } from '~/lib/env'

const LIMIT = 5

const read = (key: string): string[] => {
  if (!isClient) return []
  try {
    const stored: unknown = JSON.parse(window.localStorage.getItem(key) ?? '[]')
    return Array.isArray(stored) ? stored.filter((id) => typeof id === 'string') : []
  } catch {
    // Private-mode Safari throws on access; a broken entry is no entry.
    return []
  }
}

const write = (key: string, ids: string[]): void => {
  if (!isClient) return
  try {
    window.localStorage.setItem(key, JSON.stringify(ids))
  } catch {
    /* storage is unavailable; the list still holds for this session */
  }
}

const ids = ref<string[]>([])
let loadedKey: string | null = null

/**
 * The projects this person opened last, newest first, per team. A
 * convenience of this browser only, so it lives in localStorage: nothing
 * depends on it and the server never sees it.
 */
export function useRecentProjects() {
  const auth = useAuth()

  const key = computed(() => {
    const me = auth.me.value
    return me?.team ? `crumb:recent-projects:${me.user.id}:${me.team.id}` : null
  })

  watch(
    key,
    (value) => {
      if (value === loadedKey) return
      loadedKey = value
      ids.value = value ? read(value) : []
    },
    { immediate: true }
  )

  return {
    ids: computed(() => ids.value),
    remember: (id: string): void => {
      if (!key.value || ids.value[0] === id) return
      ids.value = [id, ...ids.value.filter((entry) => entry !== id)].slice(0, LIMIT)
      write(key.value, ids.value)
    },
  }
}
