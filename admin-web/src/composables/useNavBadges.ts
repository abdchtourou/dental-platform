import { computed } from 'vue'
import { useQuery } from '@tanstack/vue-query'
import { api, unwrap } from '@/api/client'
import { useSessionStore } from '@/stores/session'

export const NAV_BADGES_KEY = ['nav-badges'] as const

/**
 * Sidebar counters from GET /admin/nav-badges, refreshed every minute and whenever a mutation
 * invalidates `NAV_BADGES_KEY` (e.g. after a verification decision).
 */
export function useNavBadges() {
  const session = useSessionStore()
  return useQuery({
    queryKey: NAV_BADGES_KEY,
    queryFn: () => unwrap(api.GET('/admin/nav-badges')),
    enabled: computed(() => session.isAuthenticated && session.can('read')),
    refetchInterval: 60_000,
    staleTime: 20_000,
  })
}
