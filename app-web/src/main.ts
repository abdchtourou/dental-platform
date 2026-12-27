import '@fontsource/cairo/400.css'
import '@fontsource/cairo/500.css'
import '@fontsource/cairo/700.css'
import '@fontsource/cairo/800.css'
import '@fontsource/ibm-plex-mono/latin-400.css'
import '@fontsource/ibm-plex-mono/latin-500.css'
import './styles/main.css'

import { createApp } from 'vue'
import { createPinia } from 'pinia'
import { VueQueryPlugin } from '@tanstack/vue-query'

import App from './App.vue'
import { router } from './router'
import { i18n } from './i18n'
import { configureAuth } from './api/client'
import { createQueryClient } from './app/queryClient'
import { SESSION_STORAGE_KEY, useSessionStore } from './stores/session'

const app = createApp(App)
const pinia = createPinia()
const queryClient = createQueryClient()

app.use(pinia)
app.use(i18n)
app.use(VueQueryPlugin, { queryClient })

const session = useSessionStore(pinia)

configureAuth({
  getCredentials: () => session.credentials,
  onUnauthorized: () => {
    const role = session.role
    if (!role) return
    session.clear()
    queryClient.clear()
    const current = router.currentRoute.value
    if (current.meta.role) {
      void router.replace({
        name: 'login',
        params: { role },
        query: { reason: 'expired', redirect: current.fullPath },
      })
    }
  },
})

// Signed in or out in another tab: start again, so no data of the previous person stays on screen.
window.addEventListener('storage', (event) => {
  if (event.key !== null && event.key !== SESSION_STORAGE_KEY) return
  if (session.changedElsewhere()) window.location.reload()
})

app.use(router)
// The logo of index.html stays until the first page is ready; a failed download still opens the frame.
void router
  .isReady()
  .catch(() => undefined)
  .then(() => app.mount('#app'))
