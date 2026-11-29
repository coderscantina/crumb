import type { UserListQuery } from '~/api/resources/users'

/** Query keys for the REST remainder. Reactive queries key themselves as `['rq', name, args]`. */
export const queryKeys = {
  me: () => ['auth', 'me'] as const,
  users: (query: UserListQuery) => ['users', 'list', query] as const,
  roles: () => ['roles'] as const,
  invites: (page: number) => ['invites', 'list', page] as const,
  sessions: () => ['account', 'sessions'] as const,
  tokens: () => ['account', 'tokens'] as const,
  passkeys: () => ['account', 'passkeys'] as const,
  securityActivity: (page: number) => ['account', 'security-activity', page] as const,
  publicInvite: (id: string, token: string) => ['invites', 'public', id, token] as const,
  publicSignup: (id: string, token: string) => ['hosted', 'signup', id, token] as const,
  dpa: () => ['hosted', 'dpa'] as const,
  savedViews: (scope: string) => ['account', 'views', scope] as const,
  notificationSettings: () => ['account', 'notification-settings'] as const,
  translations: () => ['translations'] as const,
  translation: (locale: string) => ['translations', locale] as const,
}
