<script setup lang="ts">
/**
 * Toasts (PRD: disappear after 3.2 s; no Figma frame). Styled like the notes, with the dialog shadow,
 * at the top on phones, where they never cover the action button, and in the bottom inline-end corner from
 * 860 px, away from the sidebar. The region is a permanent
 * polite live region (present before any toast, so additions are announced); errors are `alert`s.
 */
import { storeToRefs } from 'pinia'
import { useToastStore, type ToastTone } from '@/stores/toast'
import FigmaIcon from './FigmaIcon.vue'
import IconClose from '@/assets/figma/close.svg?component'

const store = useToastStore()
const { items } = storeToRefs(store)

const toneClass: Record<ToastTone, string> = {
  ok: 'bg-success-surface text-success',
  info: 'bg-mist text-brand-text',
  warn: 'bg-warning-surface text-warning',
  err: 'bg-error-surface text-error',
}
</script>

<template>
  <section
    :aria-label="$t('toast.region')"
    aria-live="polite"
    aria-relevant="additions"
    class="pointer-events-none fixed end-4 top-[calc(4rem+env(safe-area-inset-top))] z-[70] flex w-[min(380px,calc(100vw-2rem))] flex-col gap-2 md:top-auto md:bottom-4"
  >
    <TransitionGroup name="toast">
      <div
        v-for="toast in items"
        :key="toast.id"
        :role="toast.tone === 'err' ? 'alert' : undefined"
        :class="[
          'pointer-events-auto flex items-center gap-2.5 rounded-md px-3.5 py-3 shadow-dialog type-supporting',
          toneClass[toast.tone],
        ]"
      >
        <p class="min-w-0 flex-1">{{ toast.message }}</p>
        <button
          type="button"
          class="focus-ring grid size-6 shrink-0 place-items-center rounded-xs"
          :aria-label="$t('toast.dismiss')"
          @click="store.dismiss(toast.id)"
        >
          <FigmaIcon :icon="IconClose" class="size-4" />
        </button>
      </div>
    </TransitionGroup>
  </section>
</template>

<style scoped>
.toast-enter-active,
.toast-leave-active {
  transition:
    opacity 160ms ease,
    transform 160ms ease;
}
.toast-enter-from,
.toast-leave-to {
  opacity: 0;
  transform: translateY(6px);
}
</style>
