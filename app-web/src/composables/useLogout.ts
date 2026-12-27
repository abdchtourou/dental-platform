import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useQueryClient } from '@tanstack/vue-query'
import { useSessionStore } from '@/stores/session'

/** Signs out, forgets the person's data and opens the sign-in page of the same role. */
export function useLogout() {
  const router = useRouter()
  const queryClient = useQueryClient()
  const session = useSessionStore()
  const loggingOut = ref(false)

  async function logout() {
    const role = session.role
    if (!role) return
    loggingOut.value = true
    await session.logout()
    queryClient.clear()
    await router.replace({ name: 'login', params: { role }, query: { reason: 'logout' } })
  }
  return { loggingOut, logout }
}
