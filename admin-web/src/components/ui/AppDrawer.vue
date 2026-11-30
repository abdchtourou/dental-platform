<script setup lang="ts">
import { ref } from 'vue'
/**
 * Drawer (Figma frames 25–30, 59): 480 px, full height, attached to the inline-start edge (the right
 * side in RTL, as drawn in Figma; the PRD says «from the left», Figma wins), strong shadow over the
 * backdrop, header/footer like the modal, scrolling body. Esc and backdrop click close it.
 */
import {
  DialogClose,
  DialogContent,
  DialogOverlay,
  DialogPortal,
  DialogRoot,
  DialogTitle,
  DialogDescription,
} from 'reka-ui'
import FigmaIcon from './FigmaIcon.vue'
import IconClose from '@/assets/figma/close.svg?component'

withDefaults(defineProps<{ title: string; description?: string; persistent?: boolean }>(), {
  persistent: false,
})
const open = defineModel<boolean>('open', { required: true })

function guard(event: Event, persistent: boolean) {
  if (persistent) event.preventDefault()
}

/**
 * Initial focus goes to the dialog itself (it is announced with its title), not to the close button:
 * no focus ring on open, as in the frames. Tab still cycles inside (focus trap).
 */
const content = ref<{ $el: HTMLElement } | null>(null)
function focusContent(event: Event) {
  event.preventDefault()
  content.value?.$el.focus()
}
</script>

<template>
  <DialogRoot v-model:open="open">
    <DialogPortal>
      <DialogOverlay class="drawer-overlay fixed inset-0 z-40 bg-backdrop" />
      <DialogContent
        v-bind="description ? {} : { 'aria-describedby': undefined }"
        ref="content"
        dir="rtl"
        class="drawer-content fixed inset-y-0 start-0 z-50 flex w-full max-w-[480px] flex-col bg-surface shadow-dialog focus:outline-none"
        @open-auto-focus="focusContent"
        @escape-key-down="guard($event, persistent)"
        @pointer-down-outside="guard($event, persistent)"
        @interact-outside="guard($event, persistent)"
      >
        <div class="flex items-center gap-2.5 border-b border-soft px-6 py-5">
          <DialogTitle class="min-w-0 flex-1 type-dialog-title text-primary text-balance">
            <slot name="title">{{ title }}</slot>
          </DialogTitle>
          <DialogClose
            :aria-label="$t('common.close')"
            :disabled="persistent"
            class="focus-ring grid size-8 shrink-0 place-items-center rounded-xs hover:bg-mist-2 disabled:opacity-50"
          >
            <FigmaIcon :icon="IconClose" class="size-4.5 text-icon-muted" />
          </DialogClose>
        </div>
        <DialogDescription v-if="description" class="sr-only">{{ description }}</DialogDescription>
        <div class="flex flex-1 flex-col gap-4 overflow-y-auto px-6 py-5">
          <slot />
        </div>
        <div
          v-if="$slots.footer"
          class="flex flex-wrap items-start justify-end gap-2.5 border-t border-soft px-6 py-4"
        >
          <slot name="footer" />
        </div>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>

<style scoped>
.drawer-overlay[data-state='open'] {
  animation: fade-in 160ms ease-out;
}
.drawer-content[data-state='open'] {
  animation: slide-in 200ms ease-out;
}
@keyframes fade-in {
  from {
    opacity: 0;
  }
}
@keyframes slide-in {
  from {
    transform: translateX(100%);
  }
}
</style>
