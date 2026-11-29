import { isClient } from '~/lib/env'

/**
 * The server-injected `window.__APP_CONFIG__`, typed from the PHP payload
 * class by types:generate. Read once at module load; a missing payload (unit
 * tests without setup, a broken shell) degrades to realtime off.
 */
const appConfig: App.Support.RuntimeConfigPayload | undefined = isClient
  ? window.__APP_CONFIG__
  : undefined

export const runtimeConfig = {
  version: appConfig?.version ?? '',
  apiBaseUrl: appConfig?.apiBaseUrl ?? '',
  locale: appConfig?.locale ?? 'en',
  features: {
    realtime: appConfig?.features.realtime ?? false,
    registration: appConfig?.features.registration ?? false,
    ai: appConfig?.features.ai ?? false,
    sms: appConfig?.features.sms ?? false,
    hosted: appConfig?.features.hosted ?? false,
  },
  // An echo block without a key cannot connect; null keeps the client from
  // retry-looping against a socket that is not there.
  echo: appConfig?.echo?.key ? appConfig.echo : null,
  analytics: appConfig?.analytics ?? null,
  brand: appConfig?.brand ?? {
    name: 'crumb',
    logoUrl: null,
    accent: null,
    accentForeground: null,
    accentDark: null,
    accentDarkForeground: null,
    supportEmail: null,
    supportUrl: null,
    whiteLabel: false,
  },
}
