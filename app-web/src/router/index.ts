import {
  createRouter,
  createWebHistory,
  type RouteLocationNormalized,
  type RouteLocationRaw,
  type RouteRecordRaw,
} from 'vue-router'
import { useSessionStore } from '@/stores/session'
import { HOME_ROUTE } from '@/app/navigation'
import type { AppRole } from '@/api/roles'
import { isApiError } from '@/api/errors'
import { t } from '@/i18n'
import { useToastStore } from '@/stores/toast'

declare module 'vue-router' {
  interface RouteMeta {
    /** i18n key of the page title. */
    titleKey?: string
    /** The only role that may open the page. Pages without a role are public. */
    role?: AppRole
    /** Sign-in pages: a signed-in user is sent to their home instead. */
    guestOnly?: boolean
    /** Rendered without the menu. */
    bare?: boolean
    /** Patient pages that come before the medical file is complete: the frame without the menu. */
    noMenu?: boolean
    /** Menu item to highlight when it differs from the route name. */
    nav?: string
  }
}

export const routes: RouteRecordRaw[] = [
  {
    path: '/',
    name: 'welcome',
    component: () => import('@/views/auth/WelcomeView.vue'),
    meta: { bare: true, guestOnly: true, titleKey: 'welcome.title' },
  },
  {
    path: '/:role(student|patient)/login',
    name: 'login',
    component: () => import('@/views/auth/LoginView.vue'),
    props: true,
    meta: { bare: true, guestOnly: true, titleKey: 'auth.title' },
  },

  {
    path: '/student/register',
    name: 'student-register',
    component: () => import('@/views/auth/StudentRegisterView.vue'),
    meta: { bare: true, guestOnly: true, titleKey: 'register.title' },
  },
  {
    path: '/patient/register',
    name: 'patient-register',
    component: () => import('@/views/auth/PatientRegisterView.vue'),
    meta: { bare: true, guestOnly: true, titleKey: 'register.title' },
  },

  {
    path: '/student/home',
    name: 'student-home',
    component: () => import('@/views/student/home/HomeView.vue'),
    meta: { role: 'student', titleKey: 'nav.home' },
  },
  {
    path: '/student/subscribe',
    name: 'student-subscribe',
    component: () => import('@/views/student/subscribe/OpenCourseView.vue'),
    meta: { role: 'student', titleKey: 'openCourse.title', nav: 'student-home' },
  },
  {
    path: '/student/free-course',
    name: 'student-free',
    component: () => import('@/views/student/subscribe/FreeCourseView.vue'),
    meta: { role: 'student', titleKey: 'free.title', nav: 'student-home' },
  },
  {
    path: '/student/subscribe/courses',
    name: 'student-choose',
    component: () => import('@/views/student/subscribe/ChooseCoursesView.vue'),
    meta: { role: 'student', titleKey: 'choose.title', nav: 'student-home' },
  },
  {
    path: '/student/subscribe/done',
    name: 'student-subscribed',
    component: () => import('@/views/student/subscribe/SubscribedView.vue'),
    meta: { role: 'student', titleKey: 'subscribed.title', nav: 'student-home' },
  },
  {
    path: '/student/courses',
    name: 'student-courses',
    component: () => import('@/views/student/MyCoursesView.vue'),
    meta: { role: 'student', titleKey: 'myCourses.title', nav: 'student-home' },
  },
  {
    path: '/student/courses/:id(\\d+)',
    name: 'student-course',
    component: () => import('@/views/student/CourseView.vue'),
    meta: { role: 'student', titleKey: 'course.title', nav: 'student-home' },
  },
  {
    path: '/student/progress',
    name: 'student-progress',
    component: () => import('@/views/student/ProgressView.vue'),
    meta: { role: 'student', titleKey: 'progress.title', nav: 'student-home' },
  },
  {
    path: '/student/tasks',
    name: 'student-tasks',
    component: () => import('@/views/student/tasks/TasksView.vue'),
    meta: { role: 'student', titleKey: 'tasks.title' },
  },
  {
    path: '/student/tasks/:subscription(\\d+)/:definition(\\d+)',
    name: 'student-task',
    component: () => import('@/views/student/tasks/TaskFormView.vue'),
    meta: { role: 'student', titleKey: 'task.title', nav: 'student-tasks' },
  },
  {
    path: '/student/card',
    name: 'student-card',
    component: () => import('@/views/student/tasks/CardPreviewView.vue'),
    meta: { role: 'student', titleKey: 'card.title', nav: 'student-tasks' },
  },
  {
    path: '/student/bookings',
    name: 'student-bookings',
    component: () => import('@/views/student/bookings/BookingsView.vue'),
    meta: { role: 'student', titleKey: 'bookings.title' },
  },
  {
    path: '/student/bookings/:id(\\d+)',
    name: 'student-booking',
    component: () => import('@/views/student/bookings/BookingView.vue'),
    meta: { role: 'student', titleKey: 'booking.title', nav: 'student-bookings' },
  },
  {
    path: '/student/account',
    name: 'student-account',
    component: () => import('@/views/student/account/AccountView.vue'),
    meta: { role: 'student', titleKey: 'nav.account' },
  },
  {
    path: '/student/account/details',
    name: 'student-details',
    component: () => import('@/views/student/account/DetailsView.vue'),
    meta: { role: 'student', titleKey: 'details.title', nav: 'student-account' },
  },
  {
    path: '/student/account/documents',
    name: 'student-documents',
    component: () => import('@/views/student/account/DocumentsView.vue'),
    meta: { role: 'student', titleKey: 'documents.title', nav: 'student-account' },
  },

  {
    path: '/patient/medical-file',
    name: 'patient-file',
    component: () => import('@/views/patient/account/MedicalFileView.vue'),
    meta: { role: 'patient', titleKey: 'patientFile.title', noMenu: true },
  },
  {
    path: '/patient/privacy',
    name: 'patient-privacy',
    component: () => import('@/views/patient/account/PrivacyView.vue'),
    meta: { role: 'patient', titleKey: 'privacy.title', noMenu: true },
  },
  {
    path: '/patient/doctors',
    name: 'patient-doctors',
    component: () => import('@/views/patient/doctors/DoctorsView.vue'),
    meta: { role: 'patient', titleKey: 'doctors.title' },
  },
  {
    path: '/patient/doctors/:id(\\d+)',
    name: 'patient-doctor',
    component: () => import('@/views/patient/doctors/DoctorView.vue'),
    meta: { role: 'patient', titleKey: 'doctor.title', nav: 'patient-doctors' },
  },
  {
    path: '/patient/doctors/:id(\\d+)/book/:task(\\d+)',
    name: 'patient-book',
    component: () => import('@/views/patient/doctors/BookView.vue'),
    meta: { role: 'patient', titleKey: 'book.title', nav: 'patient-doctors' },
  },
  {
    path: '/patient/bookings',
    name: 'patient-bookings',
    component: () => import('@/views/patient/bookings/MyBookingsView.vue'),
    meta: { role: 'patient', titleKey: 'nav.myBookings' },
  },
  {
    path: '/patient/account',
    name: 'patient-account',
    component: () => import('@/views/patient/account/AccountView.vue'),
    meta: { role: 'patient', titleKey: 'nav.account' },
  },
  {
    path: '/patient/account/details',
    name: 'patient-details',
    component: () => import('@/views/patient/account/BasicsView.vue'),
    meta: { role: 'patient', titleKey: 'basics.title', nav: 'patient-account' },
  },
  {
    path: '/patient/account/condition',
    name: 'patient-condition',
    component: () => import('@/views/patient/account/AddConditionView.vue'),
    meta: { role: 'patient', titleKey: 'condition.title', nav: 'patient-account' },
  },
  {
    path: '/patient/account/phone',
    name: 'patient-phone',
    component: () => import('@/views/patient/account/PhoneView.vue'),
    meta: { role: 'patient', titleKey: 'phone.title', nav: 'patient-account' },
  },

  {
    path: '/:pathMatch(.*)*',
    name: 'not-found',
    component: () => import('@/views/NotFoundView.vue'),
    meta: { bare: true, titleKey: 'pages.notFound.title' },
  },
]

/** Decides who may open a page. Exported for tests. */
export async function guard(to: RouteLocationNormalized): Promise<true | RouteLocationRaw> {
  const session = useSessionStore()

  if (to.meta.guestOnly && session.role) return { name: HOME_ROUTE[session.role] }

  const needed = to.meta.role
  if (!needed) return true

  if (!session.role) {
    return { name: 'login', params: { role: needed }, query: { redirect: to.fullPath } }
  }
  if (session.role !== needed) return { name: HOME_ROUTE[session.role] }

  if (!session.profileLoaded) {
    try {
      await session.fetchProfile()
    } catch (e) {
      if (isApiError(e) && e.isUnauthenticated) {
        session.clear()
        return {
          name: 'login',
          params: { role: needed },
          query: { reason: 'expired', redirect: to.fullPath },
        }
      }
      // Network or server failure: open the page; the shell shows the error with a retry.
    }
  }
  // The medical file is required before anything else (patient frame 03).
  if (session.patient && !session.patient.medical_profile_completed && !to.meta.noMenu) {
    return { name: 'patient-file' }
  }
  return true
}

export const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes,
  scrollBehavior: (_to, _from, saved) => saved ?? { top: 0 },
})

router.beforeEach(guard)

// A page is downloaded when it is first opened: without a connection the click would do nothing.
router.onError(() => useToastStore().error(t('errors.network')))

router.afterEach((to) => {
  const page = to.meta.titleKey ? t(to.meta.titleKey) : ''
  document.title = page ? `${page} · ${t('app.name')}` : t('app.name')
})
