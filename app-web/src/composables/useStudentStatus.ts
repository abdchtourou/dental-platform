import { computed } from 'vue'
import { useQuery } from '@tanstack/vue-query'
import { fetchSubscriptions, fetchVerification, type Subscription } from '@/api/student'
import { useSessionStore } from '@/stores/session'

export const VERIFICATION_KEY = ['student', 'verification']

/**
 * How far the student has come: verified by an admin, then subscribed with a card. The menu and the home
 * page share it. The profile is loaded once per visit, so the verification query is what notices an
 * admin's decision while the page is open.
 */
export function useStudentStatus() {
  const session = useSessionStore()
  const isStudent = computed(() => session.role === 'student' && session.student !== null)

  const verification = useQuery({
    queryKey: VERIFICATION_KEY,
    queryFn: fetchVerification,
    enabled: isStudent,
  })
  const eligibility = computed(
    () => verification.data.value?.eligibility_status ?? session.student?.eligibility_status,
  )
  const verified = computed(() => isStudent.value && eligibility.value === 'verified')

  const subscriptions = useQuery({
    queryKey: ['student', 'subscriptions'],
    queryFn: fetchSubscriptions,
    enabled: verified,
  })
  const all = computed(() => (subscriptions.data.value ?? []) as Subscription[])
  /** Credits that already have a course, and those still waiting for one. */
  const courseSubscriptions = computed(() => all.value.filter((s) => s.course && !s.expired))
  const credits = computed(() => all.value.filter((s) => s.state === 'unassigned'))
  const subscribed = computed(() => verified.value && courseSubscriptions.value.length > 0)
  /** Had a course at some time: an expired one keeps its confirmed bookings, so the tabs stay open. */
  const opened = computed(() => verified.value && all.value.some((s) => s.course))
  /** Unknown (loading or failed) is not locked: the pages themselves show what went wrong. */
  const locked = computed(
    () =>
      isStudent.value &&
      (!verified.value || (subscriptions.data.value !== undefined && !opened.value)),
  )

  return {
    verification,
    subscriptions,
    eligibility,
    verified,
    courseSubscriptions,
    credits,
    subscribed,
    opened,
    locked,
  }
}
