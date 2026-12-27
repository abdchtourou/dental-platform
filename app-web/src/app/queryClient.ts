import { QueryClient } from '@tanstack/vue-query'
import { isApiError } from '@/api/errors'

/**
 * Server data cache. Client errors (4xx) are never retried: the answer won't change. Network and 5xx
 * failures are retried twice. Mutations are never retried automatically.
 */
export function createQueryClient() {
  return new QueryClient({
    defaultOptions: {
      queries: {
        staleTime: 30_000,
        refetchOnWindowFocus: true,
        // Ask even when the browser says it is offline: the page then shows that, not an endless loading.
        networkMode: 'always',
        refetchOnReconnect: true,
        retry: (failureCount, error) => {
          if (isApiError(error) && error.status >= 400 && error.status < 500) return false
          return navigator.onLine && failureCount < 2
        },
      },
      mutations: { retry: false, networkMode: 'always' },
    },
  })
}
