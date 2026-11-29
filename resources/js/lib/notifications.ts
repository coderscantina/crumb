import type { RouteLocationRaw } from 'vue-router'

import { projectRoute } from '~/lib/project-routes'

/**
 * How each notification type looks and where clicking it goes.
 *
 * Keyed by the same stable string the server stores in `type`, so a row
 * written a year ago still renders after the PHP class behind it has been
 * renamed. A type with no entry here falls back rather than breaking the
 * list: an inbox that cannot render one row must still render the rest.
 */
export interface NotificationPresentation {
  icon: string
  /** Paints the icon. `alert` is for things the reader may need to act on. */
  tone: 'default' | 'alert'
  /** Where the row leads: a fixed place, or the place its data names. */
  to?: RouteLocationRaw | ((data: Record<string, unknown>) => RouteLocationRaw)
}

/** A publishing notification leads to the project's overview, where the review is. */
const toProjectOverview = (data: Record<string, unknown>): RouteLocationRaw =>
  typeof data.projectId === 'string' ? projectRoute(data.projectId) : { name: 'projects' }

export const notificationPresentation: Record<string, NotificationPresentation> = {
  'security.alert': {
    icon: 'lucide:shield-alert',
    tone: 'alert',
    to: { name: 'account-security' },
  },
  'scans.violations': {
    icon: 'lucide:cookie',
    tone: 'alert',
    // The scans of the project the findings are in; the list for a row written without one.
    to: (data) =>
      typeof data.projectId === 'string'
        ? projectRoute(data.projectId, 'scans')
        : { name: 'projects' },
  },
  'publishing.approval_requested': {
    icon: 'lucide:stamp',
    tone: 'alert',
    to: toProjectOverview,
  },
  'publishing.approved': {
    icon: 'lucide:check',
    tone: 'default',
    to: toProjectOverview,
  },
  'publishing.declined': {
    icon: 'lucide:circle-x',
    tone: 'alert',
    to: toProjectOverview,
  },
  'publishing.published_without_approval': {
    icon: 'lucide:upload',
    tone: 'default',
    to: toProjectOverview,
  },
  'scans.report': {
    icon: 'lucide:file-search',
    tone: 'default',
    // The signed report links stay in the email; the inbox leads to the projects.
    to: { name: 'projects' },
  },
  'people.invite_accepted': {
    icon: 'lucide:user-round-check',
    tone: 'default',
    to: { name: 'users' },
  },
}

export const fallbackNotificationPresentation: NotificationPresentation = {
  icon: 'lucide:bell',
  tone: 'default',
}

export const presentationFor = (type: string): NotificationPresentation =>
  notificationPresentation[type] ?? fallbackNotificationPresentation

/** Where clicking a notification goes, with its own data filled in. */
export const notificationRoute = (
  notification: Pick<App.Data.NotificationData, 'type' | 'data'>
): RouteLocationRaw | undefined => {
  const { to } = presentationFor(notification.type)

  return typeof to === 'function' ? to(notification.data) : to
}

export const notificationChannelIcons: Record<string, string> = {
  push: 'lucide:monitor-smartphone',
  mail: 'lucide:mail',
  sms: 'lucide:message-square-text',
}

/**
 * Notification keys carry dots (`security.alert`) and vue-i18n reads a dot as
 * a level of nesting, so the message tree uses underscores and this is the
 * one place that knows it.
 */
export const messageKeyFor = (type: string): string => type.replace(/\./g, '_')
