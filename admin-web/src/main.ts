import '@fontsource/tajawal/400.css'
import '@fontsource/tajawal/500.css'
import '@fontsource/tajawal/700.css'
import '@fontsource/tajawal/800.css'
import '@fontsource/ibm-plex-mono/latin-400.css'
import '@fontsource/ibm-plex-mono/latin-500.css'
import '@fontsource/ibm-plex-mono/latin-700.css'
import './styles/main.css'

import { createApp } from 'vue'
import { createPinia } from 'pinia'
import { VueQueryPlugin } from '@tanstack/vue-query'

import App from './App.vue'
import { router } from './router'
import { i18n } from './i18n'
import { configureAuth } from './api/client'
import { createQueryClient } from './app/queryClient'
import { useSessionStore } from './stores/session'

const app = createApp(App)
const pinia = createPinia()
const queryClient = createQueryClient()

app.use(pinia)
app.use(i18n)
app.use(VueQueryPlugin, { queryClient })

const session = useSessionStore(pinia)

configureAuth({
  getToken: () => session.token,
  onUnauthorized: () => {
    if (!session.token) return
    session.clear()
    queryClient.clear()
    const current = router.currentRoute.value
    if (current.name !== 'login') {
      void router.replace({
        name: 'login',
        query: { reason: 'expired', redirect: current.fullPath },
      })
    }
  },
  onMfaRequired: () => {
    session.markMfaSetupRequired()
    queryClient.clear()
    if (router.currentRoute.value.name !== 'mfa-setup') void router.replace({ name: 'mfa-setup' })
  },
})

app.use(router)
app.mount('#app')
