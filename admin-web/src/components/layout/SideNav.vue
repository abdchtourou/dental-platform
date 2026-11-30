<script setup lang="ts">
/**
 * Sidebar from Figma frame 01 (215:3814): 248 px white column on the inline start with a soft border,
 * logo, «ADMIN CONSOLE», groups (11 px muted labels) and 42 px items (radius 12, 20 px icon at the
 * start, coral count badge at the end; the active item is brand-filled). At the bottom: the role chip
 * (real role from GET /admin/me) and the logout button (no Figma frame; it takes the place and style of
 * the dark-mode button, which arrives in F6).
 * Below 860 px it becomes a horizontal, scrollable bar fixed at the top; group labels and the role
 * chip are hidden there (PRD section 3).
 */
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useQueryClient } from '@tanstack/vue-query'
import { useSessionStore } from '@/stores/session'
import { NAV_GROUPS, type NavItem } from '@/app/navigation'
import { useNavBadges } from '@/composables/useNavBadges'
import { formatNumber } from '@/lib/format'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import logoUrl from '@/assets/figma/logo.png'
import IconRole from '@/assets/figma/role.svg?component'
import { Moon, Sun, UserRound } from 'lucide-vue-next'
import { useThemeStore } from '@/stores/theme'

const route = useRoute()
const router = useRouter()
const session = useSessionStore()
const theme = useThemeStore()
const queryClient = useQueryClient()
const { data: badges } = useNavBadges()

const groups = computed(() =>
  NAV_GROUPS.map((g) => ({ ...g, items: g.items.filter((i) => session.can(i.permission)) })).filter(
    (g) => g.items.length > 0,
  ),
)

function isActive(item: NavItem): boolean {
  return (route.meta.nav ?? route.name) === item.routeName
}

function badgeCount(item: NavItem): number {
  if (!item.badge || !badges.value) return 0
  return badges.value[item.badge] ?? 0
}

const loggingOut = ref(false)
async function logout() {
  loggingOut.value = true
  try {
    await session.logout()
    queryClient.clear()
    await router.replace({ name: 'login', query: { reason: 'logout' } })
  } finally {
    loggingOut.value = false
  }
}
</script>

<template>
  <nav
    :aria-label="$t('nav.label')"
    class="sticky top-0 z-30 flex shrink-0 items-center gap-1 overflow-x-auto border-b border-soft bg-surface px-4 py-2 md:h-dvh md:w-62 md:flex-col md:items-stretch md:gap-0.5 md:overflow-x-visible md:overflow-y-auto md:border-e md:border-b-0 md:px-5 md:pt-7 md:pb-5"
  >
    <div class="flex shrink-0 items-center md:mx-px md:mb-0.5">
      <span
        role="img"
        :aria-label="$t('app.name')"
        class="brand-logo block h-10 w-8 md:h-16 md:w-[51px]"
        :style="{ '--logo-url': `url(${logoUrl})` }"
      />
    </div>
    <p class="hidden h-8.5 pt-0.5 pb-3.5 md:mx-px md:block">
      <span class="type-eyebrow text-muted" dir="ltr">{{ $t('app.consoleLabel') }}</span>
    </p>

    <div
      v-for="group in groups"
      :key="group.labelKey"
      class="contents md:mx-px md:flex md:flex-col md:gap-0.5"
    >
      <p class="hidden px-3 pt-3 pb-1 type-nav-group text-muted md:block" aria-hidden="true">
        {{ $t(group.labelKey) }}
      </p>
      <RouterLink
        v-for="item in group.items"
        :key="item.routeName"
        :to="{ name: item.routeName }"
        :aria-current="isActive(item) ? 'page' : undefined"
        :class="[
          'focus-ring flex h-10.5 shrink-0 items-center gap-2.5 rounded-md px-3 type-body whitespace-nowrap transition-colors',
          isActive(item) ? 'bg-brand text-on-brand' : 'text-primary hover:bg-mist-2',
        ]"
      >
        <FigmaIcon
          :icon="item.icon"
          :class="['size-5', isActive(item) ? 'text-on-brand' : 'text-brand-text']"
        />
        <span class="md:flex-1">{{ $t(item.labelKey) }}</span>
        <span
          v-if="badgeCount(item) > 0"
          class="rounded-full bg-accent px-2 py-px type-badge text-on-accent"
          :aria-label="$t('nav.badgeLabel', { count: formatNumber(badgeCount(item)) })"
        >
          {{ formatNumber(badgeCount(item)) }}
        </span>
      </RouterLink>
    </div>

    <div
      class="ms-auto flex shrink-0 items-center gap-2 md:ms-0 md:mt-auto md:flex-col md:items-stretch md:gap-0 md:pt-4"
    >
      <p
        v-if="session.role"
        class="hidden h-9.75 items-center gap-2 rounded-md bg-warning-surface px-3.5 py-2.5 md:flex"
      >
        <FigmaIcon :icon="IconRole" class="size-4 text-warning" />
        <span class="type-mono-meta text-warning">
          {{ $t('nav.role') }} <span dir="ltr">{{ $t(`roles.${session.role}`) }}</span>
        </span>
      </p>
      <RouterLink
        :to="{ name: 'account' }"
        :aria-current="route.name === 'account' ? 'page' : undefined"
        :class="[
          'focus-ring mt-0 flex h-9.25 items-center justify-center gap-1.5 rounded-md border border-soft px-3 type-meta whitespace-nowrap md:mt-2.5',
          route.name === 'account' ? 'bg-brand text-on-brand' : 'text-secondary hover:bg-mist-2',
        ]"
      >
        <UserRound :size="14" :stroke-width="1.8" aria-hidden="true" />
        {{ $t('account.nav') }}
      </RouterLink>
      <div class="md:pt-2.5">
        <button
          type="button"
          class="focus-ring flex h-9.25 w-full items-center justify-center gap-1.5 rounded-md border border-soft px-3 py-2 type-meta whitespace-nowrap text-secondary hover:bg-mist-2"
          :aria-pressed="theme.isDark"
          data-testid="theme-toggle"
          @click="theme.toggle()"
        >
          <Moon v-if="!theme.isDark" :size="14" :stroke-width="1.8" aria-hidden="true" />
          <Sun v-else :size="14" :stroke-width="1.8" aria-hidden="true" />
          {{ $t('nav.themeToggle') }}
        </button>
      </div>
      <div class="md:pt-2.5">
        <button
          type="button"
          class="focus-ring h-9.25 w-full rounded-md border border-soft px-3 py-2 type-meta whitespace-nowrap text-secondary hover:bg-mist-2 disabled:opacity-60"
          :disabled="loggingOut"
          @click="logout"
        >
          {{ loggingOut ? $t('nav.loggingOut') : $t('nav.logout') }}
        </button>
      </div>
    </div>
  </nav>
</template>
