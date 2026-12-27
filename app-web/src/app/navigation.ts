import type { Component } from 'vue'
import type { AppRole } from '@/api/roles'
import IconHome from '@/assets/figma/home.svg?component'
import IconDoc from '@/assets/figma/doc.svg?component'
import IconCalendar from '@/assets/figma/calendar.svg?component'
import IconSearch from '@/assets/figma/search.svg?component'
import IconUser from '@/assets/figma/user.svg?component'

export interface NavItem {
  routeName: string
  labelKey: string
  icon: Component
  /** The tab needs an open course: which reason is shown while it is locked (`locked.*`). */
  lock?: 'tasks' | 'bookings'
}

/** Main menu of each role: tabs at the bottom on phones, a sidebar from 860 px. */
export const NAV_ITEMS: Record<AppRole, NavItem[]> = {
  student: [
    { routeName: 'student-home', labelKey: 'nav.home', icon: IconHome },
    {
      routeName: 'student-tasks',
      labelKey: 'nav.tasks',
      icon: IconDoc,
      lock: 'tasks',
    },
    {
      routeName: 'student-bookings',
      labelKey: 'nav.bookings',
      icon: IconCalendar,
      lock: 'bookings',
    },
    { routeName: 'student-account', labelKey: 'nav.account', icon: IconUser },
  ],
  patient: [
    { routeName: 'patient-doctors', labelKey: 'nav.doctors', icon: IconSearch },
    { routeName: 'patient-bookings', labelKey: 'nav.myBookings', icon: IconCalendar },
    { routeName: 'patient-account', labelKey: 'nav.account', icon: IconUser },
  ],
}

/** The first page of each role, also where a role is sent when it opens the other role's pages. */
export const HOME_ROUTE: Record<AppRole, string> = {
  student: 'student-home',
  patient: 'patient-doctors',
}
