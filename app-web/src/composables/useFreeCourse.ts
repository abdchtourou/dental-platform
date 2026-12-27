import { computed } from 'vue'
import { useQuery } from '@tanstack/vue-query'
import { fetchFreeCourse } from '@/api/student'
import { useSessionStore } from '@/stores/session'

/**
 * The free course of the running term. Without a term (or when its state can't be loaded) `term` is
 * null and the pages offer the card only.
 */
export function useFreeCourse() {
  const session = useSessionStore()
  const query = useQuery({
    queryKey: ['student', 'free-course'],
    queryFn: fetchFreeCourse,
    enabled: computed(() => session.role === 'student' && session.student !== null),
  })
  const term = computed(() => query.data.value?.term ?? null)
  const canChoose = computed(() => query.data.value?.can_choose === true)
  const canChange = computed(() => query.data.value?.can_change === true)
  const chosen = computed(() => query.data.value?.subscription ?? null)
  /** The free course is what the student should do first: it is there and not taken yet. */
  const offered = computed(() => term.value !== null && chosen.value === null)

  return { query, term, chosen, canChoose, canChange, offered }
}
