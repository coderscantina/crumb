import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router'

import { useAuth } from '~/composables/useAuth'
import { rememberAppRoute } from '~/composables/useNavigation'
import { canAccessRouteByName, getRouteAccessRequirement } from '~/lib/access-control'
import { projectSectionRouteName, projectSections } from '~/lib/project-sections'

declare module 'vue-router' {
  interface RouteMeta {
    /**
     * Resolved by app.vue: `app` (sidebar shell), `unauthenticated`, or
     * `document` (a page that stands alone, such as a shared report).
     */
    layout?: 'app' | 'unauthenticated' | 'document'
    /** Only for signed-out visitors; signed-in users bounce to the dashboard. */
    guest?: boolean
    /** Reachable with or without a session. */
    public?: boolean
    /**
     * The place a page belongs to, inherited from its parent record. The
     * sidebar shows that place's navigation instead of the team's.
     */
    area?: 'project' | 'settings'
    /** A settings page that is a form, not a table: it reads at column width. */
    narrow?: boolean
    /** A signed-out page that holds a text to read, not a short form. */
    wide?: boolean
  }
}

/**
 * `/projects/:id/<section>`, one child per entry of `lib/project-sections.ts`.
 * The first section is the index, and it still answers the `?tab=` links that
 * mails and bookmarks from before the sections had routes carry.
 */
const projectSectionRoutes: RouteRecordRaw[] = projectSections.map((section, index) =>
  index === 0
    ? {
        path: '',
        name: projectSectionRouteName(section.name),
        component: section.component,
        beforeEnter: (to) => {
          const { tab, ...query } = to.query
          const legacy = projectSections.find((entry) => entry.name === tab)
          return legacy
            ? {
                name: projectSectionRouteName(legacy.name),
                params: to.params,
                query,
                replace: true,
              }
            : true
        },
      }
    : {
        path: section.name,
        name: projectSectionRouteName(section.name),
        component: section.component,
      }
)

const routes: RouteRecordRaw[] = [
  {
    path: '/',
    name: 'dashboard',
    component: () => import('~/pages/Dashboard.vue'),
    meta: { layout: 'app' },
  },
  {
    path: '/login',
    name: 'login',
    component: () => import('~/pages/auth/Login.vue'),
    meta: { layout: 'unauthenticated', guest: true },
  },
  {
    path: '/register',
    name: 'register',
    component: () => import('~/pages/auth/Register.vue'),
    meta: { layout: 'unauthenticated', guest: true },
  },
  {
    path: '/forgot-password',
    name: 'forgot-password',
    component: () => import('~/pages/auth/ForgotPassword.vue'),
    meta: { layout: 'unauthenticated', guest: true },
  },
  {
    path: '/reset-password',
    name: 'reset-password',
    component: () => import('~/pages/auth/ResetPassword.vue'),
    meta: { layout: 'unauthenticated', guest: true },
  },
  {
    path: '/verify-email',
    name: 'verify-email',
    component: () => import('~/pages/auth/VerifyEmail.vue'),
    meta: { layout: 'unauthenticated', public: true },
  },
  {
    path: '/invites/:id',
    name: 'invite',
    component: () => import('~/pages/invites/Accept.vue'),
    meta: { layout: 'unauthenticated', public: true },
  },
  {
    // Hosted crumb (docs/hosted.md): the waitlist, the signup an operator's
    // invite links to, and the DPA step a team passes before the app opens.
    path: '/waitlist',
    name: 'waitlist',
    component: () => import('~/pages/hosted/Waitlist.vue'),
    meta: { layout: 'unauthenticated', guest: true },
  },
  {
    path: '/signup/:id',
    name: 'signup',
    component: () => import('~/pages/hosted/Signup.vue'),
    meta: { layout: 'unauthenticated', public: true },
  },
  {
    path: '/dpa',
    name: 'dpa',
    component: () => import('~/pages/hosted/Dpa.vue'),
    meta: { layout: 'unauthenticated', wide: true },
  },
  {
    // New code on a zip install: an owner runs the migrations (decision 0014).
    path: '/upgrade',
    name: 'upgrade',
    component: () => import('~/pages/install/Upgrade.vue'),
    meta: { layout: 'unauthenticated' },
  },
  {
    // A scan report sent to a client: the signed link is the credential.
    path: '/reports/scans/:scan',
    name: 'scan-report',
    component: () => import('~/pages/reports/ScanReport.vue'),
    meta: { layout: 'document', public: true },
  },
  {
    path: '/access-denied',
    name: 'access-denied',
    component: () => import('~/pages/AccessDenied.vue'),
    meta: { layout: 'app' },
  },
  {
    // Everything about the person, the team and the installation, out of the
    // way of the product. One parent, so the sidebar shows the settings
    // navigation for all of it; each child keeps its own ability.
    path: '/settings',
    name: 'settings',
    component: () => import('~/pages/settings/Layout.vue'),
    meta: { layout: 'app', area: 'settings' },
    // The one settings page everybody may open.
    redirect: { name: 'account-profile' },
    children: [
      {
        path: 'profile',
        name: 'account-profile',
        component: () => import('~/pages/account/Profile.vue'),
        meta: { narrow: true },
      },
      {
        path: 'security',
        name: 'account-security',
        component: () => import('~/pages/account/Security.vue'),
        meta: { narrow: true },
      },
      {
        path: 'notifications',
        name: 'account-notifications',
        component: () => import('~/pages/account/Notifications.vue'),
        meta: { narrow: true },
      },
      {
        path: 'data',
        name: 'account-data',
        component: () => import('~/pages/account/Data.vue'),
        meta: { narrow: true },
      },
      {
        path: 'api',
        name: 'account-api',
        component: () => import('~/pages/account/Api.vue'),
        meta: { narrow: true },
      },
      {
        path: 'team',
        name: 'team-settings',
        component: () => import('~/pages/settings/Team.vue'),
        meta: { narrow: true },
      },
      {
        path: 'users',
        name: 'users',
        component: () => import('~/pages/people/Index.vue'),
      },
      {
        path: 'webhooks',
        name: 'webhooks',
        component: () => import('~/pages/webhooks/Index.vue'),
      },
      {
        path: 'branding',
        name: 'branding',
        component: () => import('~/pages/branding/Index.vue'),
        meta: { narrow: true },
      },
      {
        path: 'translations',
        name: 'translations',
        component: () => import('~/pages/translations/Index.vue'),
      },
      {
        path: 'translations/:locale',
        name: 'translation',
        component: () => import('~/pages/translations/Show.vue'),
      },
      {
        path: 'scanners',
        name: 'scanners',
        component: () => import('~/pages/scanners/Index.vue'),
      },
      {
        path: 'tcf',
        name: 'tcf-suspensions',
        component: () => import('~/pages/tcf/Suspensions.vue'),
      },
    ],
  },
  // Where these pages lived before the settings area. Mails and bookmarks
  // still point here.
  { path: '/account', redirect: { name: 'account-profile' } },
  ...['profile', 'security', 'notifications', 'data', 'api'].map((page): RouteRecordRaw => ({
    path: `/account/${page}`,
    redirect: (to) => ({ name: `account-${page}`, query: to.query, hash: to.hash }),
  })),
  ...['users', 'webhooks', 'translations', 'scanners'].map((page): RouteRecordRaw => ({
    path: `/${page}`,
    redirect: (to) => ({ name: page, query: to.query, hash: to.hash }),
  })),
  {
    path: '/translations/:locale',
    redirect: (to) => ({ name: 'translation', params: to.params }),
  },
  {
    // The inbox. Not in the sidebar: it hangs off the bell in the header,
    // where the badge already says whether it is worth opening.
    path: '/notifications',
    name: 'notifications',
    component: () => import('~/pages/notifications/Index.vue'),
    meta: { layout: 'app' },
  },
  {
    path: '/assistant',
    name: 'assistant',
    component: () => import('~/pages/ai/Assistant.vue'),
    meta: { layout: 'app' },
  },
  {
    // Opened from the mail sent to the new address, often in the browser that
    // holds the mailbox rather than the one that asked for the change. The
    // token in the URL is the proof, so no session is required.
    path: '/account/email/confirm',
    name: 'account-email-confirm',
    component: () => import('~/pages/account/ConfirmEmail.vue'),
    meta: { layout: 'unauthenticated', public: true },
  },
  {
    path: '/clients',
    name: 'clients',
    component: () => import('~/pages/clients/Index.vue'),
    meta: { layout: 'app' },
  },
  {
    path: '/projects',
    name: 'projects',
    component: () => import('~/pages/projects/Index.vue'),
    meta: { layout: 'app' },
  },
  {
    // A project is a place: the layout loads it once and the sidebar lists
    // its sections while it is open.
    path: '/projects/:id',
    component: () => import('~/pages/projects/Layout.vue'),
    meta: { layout: 'app', area: 'project' },
    children: projectSectionRoutes,
  },
  {
    path: '/consent',
    name: 'consent',
    component: () => import('~/pages/consent/Index.vue'),
    meta: { layout: 'app' },
  },
  // kit:routes
  // A real page, not a redirect to `/`: silently landing on the dashboard
  // hides typos and broken links instead of reporting them. Still behind the
  // guard, so a signed-out visitor goes to login like anywhere else.
  {
    path: '/:pathMatch(.*)*',
    name: 'not-found',
    component: () => import('~/pages/NotFound.vue'),
    meta: { layout: 'app' },
  },
]

export const router = createRouter({
  history: createWebHistory(),
  routes,
  scrollBehavior: (to, _from, savedPosition) =>
    savedPosition ?? (to.hash ? { el: to.hash } : { top: 0 }),
})

// No view transitions here on purpose: they were tried and reverted.
router.beforeEach(async (to) => {
  const auth = useAuth()

  await auth.init()

  const routeName = typeof to.name === 'string' ? to.name : null

  if (to.meta.guest && auth.isAuthenticated.value) {
    return { name: 'dashboard' }
  }

  // Fail closed: a protected route needs a ready, authenticated session.
  if (!to.meta.guest && !to.meta.public && (!auth.ready.value || !auth.isAuthenticated.value)) {
    return { name: 'login', query: { return: to.fullPath } }
  }

  // Hosted crumb: nothing of the team opens before its DPA is accepted.
  if (auth.me.value?.dpaRequired && !to.meta.public && routeName !== 'dpa') {
    return { name: 'dpa' }
  }

  // The database waits for the new code's migrations: nothing else opens.
  if (auth.me.value?.upgrade && !to.meta.public && routeName !== 'upgrade') {
    return { name: 'upgrade' }
  }

  if (routeName === 'access-denied' || !routeName || !getRouteAccessRequirement(routeName)) {
    return true
  }

  if (!canAccessRouteByName(routeName, { me: auth.me.value, routeName })) {
    return { name: 'access-denied', query: { from: to.fullPath, scope: 'global' } }
  }

  return true
})

router.afterEach((to) => rememberAppRoute(to))
