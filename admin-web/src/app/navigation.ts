import type { Component } from 'vue'
import { CalendarClock, CalendarRange, MessageCircle } from 'lucide-vue-next'
import type { Permission } from '@/stores/session'
import IconHome from '@/assets/figma/nav-home.svg?component'
import IconUniversities from '@/assets/figma/nav-universities.svg?component'
import IconBatches from '@/assets/figma/nav-batches.svg?component'
import IconCardSearch from '@/assets/figma/nav-card-search.svg?component'
import IconOffices from '@/assets/figma/nav-offices.svg?component'
import IconVerifications from '@/assets/figma/nav-verifications.svg?component'
import IconStudents from '@/assets/figma/nav-students.svg?component'
import IconPatients from '@/assets/figma/nav-patients.svg?component'
import IconActivationLog from '@/assets/figma/nav-activation-log.svg?component'
import IconAdmins from '@/assets/figma/nav-admins.svg?component'

/** Keys of GET /admin/nav-badges shown as sidebar badges (three drawn in Figma frame 01, plus the contacts). */
export type BadgeKey =
  'pending_verifications' | 'open_reports' | 'open_fraud_alerts' | 'open_contacts'

export interface NavItem {
  routeName: string
  labelKey: string
  icon: Component
  permission: Permission
  badge?: BadgeKey
}

export interface NavGroup {
  labelKey: string
  items: NavItem[]
}

/**
 * Sidebar from Figma frame 01 (215:3814). The «عرض توضيحي / محاكاة تطبيق الطالب» group is not built
 * (the simulator does not exist in the backend).
 */
export const NAV_GROUPS: NavGroup[] = [
  {
    labelKey: 'nav.groups.overview',
    items: [{ routeName: 'home', labelKey: 'nav.home', icon: IconHome, permission: 'read' }],
  },
  {
    labelKey: 'nav.groups.setup',
    items: [
      {
        routeName: 'universities',
        labelKey: 'nav.universities',
        icon: IconUniversities,
        permission: 'read',
      },
      {
        // Not in Figma (added with backend product decision 2): lucide icon, same 20 px slot.
        routeName: 'academic-years',
        labelKey: 'nav.academicYears',
        icon: CalendarRange,
        permission: 'read',
      },
      // Not in Figma either: the dates of the free course.
      { routeName: 'terms', labelKey: 'nav.terms', icon: CalendarClock, permission: 'read' },
    ],
  },
  {
    labelKey: 'nav.groups.cards',
    items: [
      { routeName: 'batches', labelKey: 'nav.batches', icon: IconBatches, permission: 'read' },
      {
        routeName: 'card-lookup',
        labelKey: 'nav.cardLookup',
        icon: IconCardSearch,
        permission: 'cards.lookup',
      },
      { routeName: 'offices', labelKey: 'nav.offices', icon: IconOffices, permission: 'read' },
    ],
  },
  {
    labelKey: 'nav.groups.users',
    items: [
      {
        routeName: 'verifications',
        labelKey: 'nav.verifications',
        icon: IconVerifications,
        // Hidden for support: reviewing ID documents needs verifications.review.
        permission: 'verifications.review',
        badge: 'pending_verifications',
      },
      { routeName: 'students', labelKey: 'nav.students', icon: IconStudents, permission: 'read' },
      {
        routeName: 'patients',
        labelKey: 'nav.patients',
        icon: IconPatients,
        permission: 'read',
        badge: 'open_reports',
      },
      {
        // Not in Figma: asked for by the notes of the launch design (FE-28).
        routeName: 'contacts',
        labelKey: 'nav.contacts',
        icon: MessageCircle,
        permission: 'contacts.handle',
        badge: 'open_contacts',
      },
    ],
  },
  {
    labelKey: 'nav.groups.monitoring',
    items: [
      {
        routeName: 'activation-log',
        labelKey: 'nav.activationLog',
        icon: IconActivationLog,
        permission: 'cards.lookup',
        badge: 'open_fraud_alerts',
      },
      {
        routeName: 'admins',
        labelKey: 'nav.admins',
        icon: IconAdmins,
        permission: 'admins.manage',
      },
    ],
  },
]
