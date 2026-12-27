<script setup lang="ts">
/**
 * Page frame. Phones: logo bar, content and bottom tabs. From 860 px: sidebar and a centered content
 * column; pages with `noMenu` keep the logo bar only. If the profile could not be loaded, the content area shows the error with a retry.
 */
import { ref } from 'vue'
import { useSessionStore } from '@/stores/session'
import { networkError } from '@/api/errors'
import BrandLogo from './BrandLogo.vue'
import AppNav from './AppNav.vue'
import ErrorState from '@/components/ui/ErrorState.vue'

const session = useSessionStore()
const retrying = ref(false)

async function retryProfile() {
  retrying.value = true
  try {
    await session.fetchProfile()
  } catch {
    // session.profileError holds the reason, shown below
  } finally {
    retrying.value = false
  }
}
</script>

<template>
  <div
    :class="[
      'flex min-h-dvh flex-col bg-paper pt-[env(safe-area-inset-top)]',
      $route.meta.noMenu ? '[--nav-height:0px]' : 'md:flex-row',
    ]"
  >
    <a
      href="#main"
      class="focus-ring sr-only z-50 rounded-md bg-brand px-4 py-2 text-on-brand focus:not-sr-only focus:fixed focus:start-4 focus:top-4"
    >
      {{ $t('app.skipToContent') }}
    </a>
    <header
      :class="[
        'flex h-14 shrink-0 items-center bg-surface px-5 sm:px-8',
        $route.meta.noMenu ? '' : 'md:hidden',
      ]"
    >
      <BrandLogo class="h-9 w-[74.6px]" />
    </header>
    <AppNav v-if="!$route.meta.noMenu" />
    <main
      id="main"
      tabindex="-1"
      class="flex min-w-0 flex-1 flex-col px-5 pb-[calc(var(--nav-height)+1.5rem)] focus:outline-none sm:px-8 md:pt-6 md:pb-12"
    >
      <div class="mx-auto flex w-full max-w-[1120px] flex-1 flex-col gap-4 md:flex-none">
        <template v-if="!session.profileLoaded">
          <h1 class="sr-only">{{ $t($route.meta.titleKey ?? 'app.name') }}</h1>
          <ErrorState
            class="mt-4"
            :error="session.profileError ?? networkError()"
            :retrying="retrying"
            @retry="retryProfile"
          />
        </template>
        <slot v-else />
      </div>
    </main>
  </div>
</template>
