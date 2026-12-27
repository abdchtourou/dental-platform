<script setup lang="ts">
/**
 * Main menu of the signed-in role. Phones: tabs fixed at the bottom (frame 04). From 860 px: a 248 px
 * sidebar. Tabs that need a subscription show a lock and open an explanation instead (frame 05).
 */
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'
import { useSessionStore } from '@/stores/session'
import { NAV_ITEMS, type NavItem } from '@/app/navigation'
import { useStudentStatus } from '@/composables/useStudentStatus'
import { useBookings } from '@/composables/useBookings'
import { formatNumber } from '@/lib/format'
import BrandLogo from './BrandLogo.vue'
import LockedTabSheet from '@/components/student/LockedTabSheet.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import IconLock from '@/assets/figma/lock-sm.svg?component'

const route = useRoute()
const session = useSessionStore()
const { locked } = useStudentStatus()
const pending = useBookings('pending')
const waiting = computed(() => pending.data.value?.counts.pending ?? 0)

const items = computed(() => (session.role ? NAV_ITEMS[session.role] : []))

function isActive(item: NavItem): boolean {
  return (route.meta.nav ?? route.name) === item.routeName
}
function isLocked(item: NavItem): boolean {
  return item.lock !== undefined && locked.value
}

const sheetOpen = ref(false)
const lockedItem = ref<NavItem | null>(null)
function explain(item: NavItem) {
  lockedItem.value = item
  sheetOpen.value = true
}

const itemClass =
  'focus-ring relative flex min-w-0 flex-1 flex-col items-center gap-0.5 rounded-md py-1.5 transition-colors md:h-11 md:flex-none md:flex-row md:gap-2.5 md:px-3 md:py-0'
</script>

<template>
  <nav
    :aria-label="$t('nav.label')"
    class="fixed inset-x-0 bottom-0 z-30 flex border-t border-soft bg-surface px-1.5 pt-1.5 pb-[calc(0.375rem+env(safe-area-inset-bottom))] md:sticky md:inset-x-auto md:top-0 md:bottom-auto md:h-dvh md:w-62 md:shrink-0 md:flex-col md:gap-1 md:overflow-y-auto md:border-e md:border-t-0 md:px-5 md:pt-7 md:pb-5"
  >
    <BrandLogo class="mb-6 hidden h-12 w-[99px] md:block" />
    <template v-for="item in items" :key="item.routeName">
      <button
        v-if="isLocked(item)"
        type="button"
        aria-haspopup="dialog"
        :class="[itemClass, 'cursor-pointer text-muted hover:bg-mist-2']"
        @click="explain(item)"
      >
        <span class="grid h-7 w-11 place-items-center opacity-55 md:w-auto">
          <component :is="item.icon" class="size-5.5 shrink-0" aria-hidden="true" />
        </span>
        <span class="max-w-full truncate type-nav md:type-compact">{{ $t(item.labelKey) }}</span>
        <span class="sr-only">{{ $t('nav.locked') }}</span>
        <span
          class="absolute start-[calc(50%-1.875rem)] top-0.5 grid size-4 place-items-center rounded-full bg-neutral text-secondary md:static md:ms-auto md:size-5"
        >
          <FigmaIcon :icon="IconLock" />
        </span>
      </button>
      <RouterLink
        v-else
        :to="{ name: item.routeName }"
        :aria-current="isActive(item) ? 'page' : undefined"
        :class="[
          itemClass,
          isActive(item)
            ? 'text-brand-text md:bg-brand md:text-on-brand'
            : 'text-muted hover:bg-mist-2 md:text-primary',
        ]"
      >
        <span
          :class="[
            'grid h-7 w-11 place-items-center rounded-full md:w-auto md:bg-transparent',
            isActive(item) ? 'bg-mist' : '',
          ]"
        >
          <component :is="item.icon" class="size-5.5 shrink-0" aria-hidden="true" />
        </span>
        <span
          :class="[
            'max-w-full truncate',
            isActive(item) ? 'type-nav-strong md:type-label-strong' : 'type-nav md:type-compact',
          ]"
        >
          {{ $t(item.labelKey) }}
        </span>
        <span
          v-if="item.routeName === 'student-bookings' && waiting > 0"
          class="absolute start-[calc(50%-1.875rem)] top-0.5 grid h-4 min-w-4 place-items-center rounded-full bg-accent px-1 type-badge text-on-accent md:static md:ms-auto md:h-5 md:min-w-5"
        >
          {{ formatNumber(waiting) }}
          <span class="sr-only">{{ $t('nav.waiting') }}</span>
        </span>
      </RouterLink>
    </template>
  </nav>
  <LockedTabSheet
    v-if="lockedItem?.lock"
    v-model:open="sheetOpen"
    :tab="$t(lockedItem.labelKey)"
    :lock="lockedItem.lock"
  />
</template>
