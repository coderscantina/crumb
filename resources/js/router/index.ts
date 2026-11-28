import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router'

import { useAuth } from '~/composables/useAuth'
import { canAccessRouteByName, getRouteAccessRequirement } from '~/lib/access-control'

declare module 'vue-router' {
  interface RouteMeta {
    /** Resolved by app.vue: `app` (sidebar shell) or `unauthenticated`. */
    layout?: 'app' | 'unauthenticated'
    /** Only for signed-out visitors; signed-in users bounce to the dashboard. */
    guest?: boolean
    /** Reachable with or without a session. */
    public?: boolean
  }
}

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
    meta: { layout: 'unauthenticated' },
  },
  {
    // New code on a zip install: an owner runs the migrations (decision 0014).
    path: '/upgrade',
    name: 'upgrade',
    component: () => import('~/pages/install/Upgrade.vue'),
    meta: { layout: 'unauthenticated' },
  },
  {
    path: '/access-denied',
    name: 'access-denied',
    component: () => import('~/pages/AccessDenied.vue'),
    meta: { layout: 'app' },
  },
  {
    path: '/users',
    name: 'users',
    component: () => import('~/pages/people/Index.vue'),
    meta: { layout: 'app' },
  },
  {
    // One parent for the account area, so the sub-nav and the identity block
    // stay mounted while the page under them changes.
    path: '/account',
    component: () => import('~/pages/account/Layout.vue'),
    redirect: { name: 'account-profile' },
    meta: { layout: 'app' },
    children: [
      {
        path: 'profile',
        name: 'account-profile',
        component: () => import('~/pages/account/Profile.vue'),
        meta: { layout: 'app' },
      },
      {
        path: 'security',
        name: 'account-security',
        component: () => import('~/pages/account/Security.vue'),
        meta: { layout: 'app' },
      },
      {
        path: 'notifications',
        name: 'account-notifications',
        component: () => import('~/pages/account/Notifications.vue'),
        meta: { layout: 'app' },
      },
      {
        path: 'data',
        name: 'account-data',
        component: () => import('~/pages/account/Data.vue'),
        meta: { layout: 'app' },
      },
      {
        path: 'api',
        name: 'account-api',
        component: () => import('~/pages/account/Api.vue'),
        meta: { layout: 'app' },
      },
    ],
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
    path: '/webhooks',
    name: 'webhooks',
    component: () => import('~/pages/webhooks/Index.vue'),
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
    path: '/projects/:id',
    name: 'project',
    component: () => import('~/pages/projects/Show.vue'),
    meta: { layout: 'app' },
  },
  {
    path: '/translations',
    name: 'translations',
    component: () => import('~/pages/translations/Index.vue'),
    meta: { layout: 'app' },
  },
  {
    path: '/translations/:locale',
    name: 'translation',
    component: () => import('~/pages/translations/Show.vue'),
    meta: { layout: 'app' },
  },
  {
    path: '/consent',
    name: 'consent',
    component: () => import('~/pages/consent/Index.vue'),
    meta: { layout: 'app' },
  },
  {
    path: '/scanners',
    name: 'scanners',
    component: () => import('~/pages/scanners/Index.vue'),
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
