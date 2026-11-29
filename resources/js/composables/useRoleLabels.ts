import { useI18n } from '~/plugins/i18n'

/** The roles crumb ships. Another one, added by an install, shows under the name the server gives it. */
const KNOWN_ROLES = ['owner', 'admin', 'member', 'client'] as const
type KnownRole = (typeof KNOWN_ROLES)[number]

const isKnown = (key: string | null): key is KnownRole => KNOWN_ROLES.some((role) => role === key)

/**
 * A role's name and what it may do, in plain words. One place, so the people
 * list, the invitation and the role picker say the same thing.
 */
export function useRoleLabels() {
  const { t } = useI18n()

  return {
    name: (key: string | null, fallback?: string): string =>
      isKnown(key) ? t(`users.roles.${key}.name`) : (fallback ?? key ?? '–'),
    hint: (key: string | null): string | null =>
      isKnown(key) ? t(`users.roles.${key}.hint`) : null,
  }
}
