import { computed } from 'vue'

import { useAuth } from '~/composables/useAuth'
import { runtimeConfig } from '~/lib/runtime-config'

/**
 * The brand the shell wears: the current team's from `auth/me`, or the
 * install's before anyone signs in. Resolved on the server, so a field the
 * team leaves empty already carries the install value.
 */
export function useBrand() {
  const auth = useAuth()

  return computed<App.Data.BrandData>(() => auth.me.value?.brand ?? runtimeConfig.brand)
}

/**
 * Sets the accent tokens on <html> from the brand, in the variant made for the
 * current mode; a brand without one hands back to the picker.
 */
export function applyBrandAccent(brand: App.Data.BrandData, dark: boolean): void {
  const style = document.documentElement.style
  const accent = dark ? brand.accentDark : brand.accent
  const foreground = dark ? brand.accentDarkForeground : brand.accentForeground

  if (accent && foreground) {
    style.setProperty('--accent', accent)
    style.setProperty('--accent-hover', `color-mix(in oklch, ${accent} 85%, ${foreground})`)
    style.setProperty('--accent-foreground', foreground)
    return
  }

  for (const token of ['--accent', '--accent-hover', '--accent-foreground'])
    style.removeProperty(token)
}
