<script setup lang="ts">
/**
 * Page frame (Figma: sidebar 248 px on the right, content 32 px padding, 48 px at the bottom, 20 px
 * between blocks). If the profile (GET /admin/me) could not be loaded the content area shows the error
 * with a retry instead of a page that would have no permissions.
 */
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useSessionStore } from '@/stores/session'
import SideNav from './SideNav.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import { networkError } from '@/api/errors'

const session = useSessionStore()
const route = useRoute()
const router = useRouter()

const retrying = ref(false)

async function retryProfile() {
  retrying.value = true
  try {
    await session.fetchProfile()
    await router.replace(route.fullPath)
  } catch {
    // session.profileError holds the reason, shown below
  } finally {
    retrying.value = false
  }
}
</script>

<template>
  <div class="flex min-h-dvh flex-col bg-paper md:flex-row">
    <a
      href="#main"
      class="focus-ring sr-only z-50 rounded-md bg-brand px-4 py-2 text-on-brand focus:not-sr-only focus:fixed focus:start-4 focus:top-4"
    >
      {{ $t('app.skipToContent') }}
    </a>
    <SideNav class="print:hidden" />
    <main
      id="main"
      tabindex="-1"
      class="flex min-w-0 flex-1 flex-col gap-5 px-4 pt-6 pb-12 focus:outline-none sm:px-8 sm:pt-8"
    >
      <ErrorState
        v-if="!session.profileLoaded"
        :error="session.profileError ?? networkError()"
        :retrying="retrying"
        @retry="retryProfile"
      />
      <slot v-else />
    </main>
  </div>
</template>
