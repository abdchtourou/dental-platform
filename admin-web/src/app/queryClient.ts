import { MutationCache, QueryClient } from '@tanstack/vue-query'
import { isApiError } from '@/api/errors'

/** Queries summarising the whole system: stale after ANY successful change made in this tab. */
const SUMMARY_KEYS = [['dashboard'], ['nav-badges']] as const

/**
 * Server data cache. Client errors (4xx) are never retried: the answer won't change. Network and 5xx
 * failures are retried twice. Mutations are never retried automatically (idempotent ones are retried
 * by the user with the same Idempotency-Key).
 *
 * After every successful mutation the dashboard and the nav badges are marked stale (F5): a mounted one
 * refetches once, an unmounted one refetches when it is shown again. No polling is needed for that.
 */
export function createQueryClient() {
  const mutationCache = new MutationCache({
    onSuccess: () => {
      for (const queryKey of SUMMARY_KEYS) void client.invalidateQueries({ queryKey })
    },
  })
  const client: QueryClient = new QueryClient({
    mutationCache,
    defaultOptions: {
      queries: {
        staleTime: 30_000,
        refetchOnWindowFocus: true,
        retry: (failureCount, error) => {
          if (isApiError(error) && error.status >= 400 && error.status < 500) return false
          return failureCount < 2
        },
      },
      mutations: { retry: false },
    },
  })
  return client
}
