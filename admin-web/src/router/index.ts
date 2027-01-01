import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router'
import { useSessionStore, type Permission } from '@/stores/session'
import { isApiError } from '@/api/errors'
import { t } from '@/i18n'

declare module 'vue-router' {
  interface RouteMeta {
    /** i18n key of the page title (document.title and placeholders). */
    titleKey?: string
    /** Reachable without a session (login, error pages). */
    public?: boolean
    /** Permission from GET /admin/me needed to open the page. */
    permission?: Permission
    /** Phase that builds the page; while it is not built a placeholder is shown. */
    phase?: string
    /** Rendered without the sidebar. */
    bare?: boolean
    /** Sidebar item to highlight when it differs from the route name. */
    nav?: string
  }
}

const routes: RouteRecordRaw[] = [
  { path: '/', redirect: { name: 'home' } },
  {
    path: '/login',
    name: 'login',
    component: () => import('@/views/auth/LoginView.vue'),
    meta: { public: true, bare: true, titleKey: 'auth.title' },
  },
  {
    path: '/mfa/setup',
    name: 'mfa-setup',
    component: () => import('@/views/auth/MfaSetupView.vue'),
    meta: { bare: true, titleKey: 'auth.setup.title' },
  },
  {
    path: '/home',
    name: 'home',
    component: () => import('@/views/HomeView.vue'),
    meta: { permission: 'read', titleKey: 'nav.home' },
  },
  {
    path: '/universities',
    name: 'universities',
    component: () => import('@/views/universities/UniversitiesView.vue'),
    meta: { permission: 'read', titleKey: 'nav.universities' },
  },
  {
    path: '/universities/:id(\\d+)/:tab(courses|tiers|batches|settings)?',
    name: 'university',
    component: () => import('@/views/universities/UniversityView.vue'),
    meta: { permission: 'read', titleKey: 'nav.universities', nav: 'universities' },
  },
  {
    path: '/academic-years',
    name: 'academic-years',
    component: () => import('@/views/academicYears/AcademicYearsView.vue'),
    // Every role reads; the write controls need academic_years.manage (super admin).
    meta: { permission: 'read', titleKey: 'nav.academicYears' },
  },
  {
    path: '/terms',
    name: 'terms',
    component: () => import('@/views/terms/TermsView.vue'),
    // Every role reads; the write controls need terms.manage (super admin).
    meta: { permission: 'read', titleKey: 'nav.terms' },
  },
  {
    path: '/batches/:id(\\d+)?',
    name: 'batches',
    component: () => import('@/views/batches/BatchesView.vue'),
    meta: { permission: 'read', titleKey: 'nav.batches' },
  },
  {
    path: '/cards/print',
    name: 'print-cards',
    component: () => import('@/views/cards/PrintCardsView.vue'),
    // Whoever may export the file may open it.
    meta: { permission: 'batches.create', titleKey: 'printCards.title', nav: 'batches' },
  },
  {
    path: '/cards/lookup',
    name: 'card-lookup',
    component: () => import('@/views/cards/CardLookupView.vue'),
    meta: { permission: 'cards.lookup', titleKey: 'nav.cardLookup' },
  },
  {
    path: '/offices/:id(\\d+)?',
    name: 'offices',
    component: () => import('@/views/offices/OfficesView.vue'),
    meta: { permission: 'read', titleKey: 'nav.offices' },
  },
  {
    path: '/verifications/:id(\\d+)?',
    name: 'verifications',
    component: () => import('@/views/verifications/VerificationsView.vue'),
    // ID documents are personal data: super admin and auditor only (support has no access).
    meta: { permission: 'verifications.review', titleKey: 'nav.verifications' },
  },
  {
    path: '/students/:id(\\d+)?',
    name: 'students',
    component: () => import('@/views/students/StudentsView.vue'),
    meta: { permission: 'read', titleKey: 'nav.students' },
  },
  {
    path: '/patients/:reportId(\\d+)?',
    name: 'patients',
    component: () => import('@/views/patients/PatientsView.vue'),
    meta: { permission: 'read', titleKey: 'nav.patients' },
  },
  {
    path: '/contacts',
    name: 'contacts',
    component: () => import('@/views/contacts/ContactsView.vue'),
    meta: { permission: 'contacts.handle', titleKey: 'nav.contacts' },
  },
  {
    path: '/activation-log',
    name: 'activation-log',
    component: () => import('@/views/activation/ActivationLogView.vue'),
    meta: { permission: 'cards.lookup', titleKey: 'nav.activationLog' },
  },
  {
    path: '/admins',
    name: 'admins',
    component: () => import('@/views/admins/AdminsView.vue'),
    meta: { permission: 'admins.manage', titleKey: 'nav.admins' },
  },
  {
    path: '/account',
    name: 'account',
    component: () => import('@/views/account/AccountView.vue'),
    meta: { titleKey: 'account.title' },
  },
  {
    path: '/403',
    name: 'forbidden',
    component: () => import('@/views/ForbiddenView.vue'),
    meta: { titleKey: 'pages.forbidden.title' },
  },
  {
    path: '/:pathMatch(.*)*',
    name: 'not-found',
    component: () => import('@/views/NotFoundView.vue'),
    meta: { titleKey: 'pages.notFound.title' },
  },
]

if (import.meta.env.DEV) {
  // Component gallery for visual checks against Figma. Not part of production builds.
  routes.splice(routes.length - 1, 0, {
    path: '/_ui',
    name: 'ui-gallery',
    component: () => import('@/views/dev/UiGalleryView.vue'),
    meta: { permission: 'read', titleKey: 'app.name' },
  })
}

export const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes,
  scrollBehavior: () => ({ top: 0 }),
})

router.beforeEach(async (to) => {
  const session = useSessionStore()

  if (to.meta.public) {
    if (to.name === 'login' && session.isAuthenticated) return { name: 'home' }
    if (to.name === 'login' && session.needsMfaSetup) return { name: 'mfa-setup' }
    return true
  }

  if (session.needsMfaSetup) {
    return to.name === 'mfa-setup' ? true : { name: 'mfa-setup' }
  }
  if (to.name === 'mfa-setup') {
    return session.isAuthenticated ? { name: 'home' } : { name: 'login' }
  }

  if (!session.isAuthenticated) {
    return { name: 'login', query: to.fullPath !== '/home' ? { redirect: to.fullPath } : {} }
  }

  if (!session.profileLoaded) {
    try {
      await session.fetchProfile()
    } catch (e) {
      // 401 and 403 mfa_required are handled by the API client hooks (session cleared / restricted).
      if (isApiError(e) && e.isUnauthenticated) {
        session.clear()
        return { name: 'login', query: { reason: 'expired', redirect: to.fullPath } }
      }
      if (session.needsMfaSetup) return { name: 'mfa-setup' }
      // Network or server failure: let the page render; the shell shows the error with a retry.
      return true
    }
  }

  if (to.meta.permission && !session.can(to.meta.permission)) {
    return { name: 'forbidden', query: { from: to.fullPath } }
  }
  return true
})

router.afterEach((to) => {
  const page = to.meta.titleKey ? t(to.meta.titleKey) : ''
  document.title = page ? `${page} · ${t('app.name')}` : t('app.name')
})
