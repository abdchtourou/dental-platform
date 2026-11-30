<script setup lang="ts">
import { ref } from 'vue'
/**
 * Modal (Figma frames 11, 13, 16): 580 px white dialog, radius 20, strong shadow over a 50 % ink
 * backdrop. Header (title 17 px ExtraBold, 32 px close button) and footer separated by soft borders,
 * padding 20/24. Esc, backdrop click and the close button close it; focus is trapped inside (Reka).
 * Footer buttons sit at the inline end: put Cancel first, then the primary action.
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

withDefaults(
  defineProps<{
    title: string
    description?: string
    width?: number
    /** Block closing while a request is running. */
    persistent?: boolean
  }>(),
  { width: 580, persistent: false },
)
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
      <DialogOverlay class="modal-overlay fixed inset-0 z-40 bg-backdrop" />
      <div
        class="pointer-events-none fixed inset-0 z-50 flex items-center justify-center overflow-y-auto p-4"
      >
        <DialogContent
          v-bind="description ? {} : { 'aria-describedby': undefined }"
          ref="content"
          dir="rtl"
          class="modal-content pointer-events-auto flex max-h-[calc(100dvh-2rem)] w-full flex-col overflow-hidden rounded-2xl bg-surface shadow-dialog focus:outline-none"
          :style="{ maxWidth: `${width}px` }"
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
              class="focus-ring grid size-8 shrink-0 place-items-center rounded-xs text-icon-muted hover:bg-mist-2 disabled:opacity-50"
            >
              <FigmaIcon :icon="IconClose" class="size-4.5 text-icon-muted" />
            </DialogClose>
          </div>
          <DialogDescription v-if="description" class="sr-only">{{
            description
          }}</DialogDescription>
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
      </div>
    </DialogPortal>
  </DialogRoot>
</template>

<style scoped>
.modal-overlay[data-state='open'] {
  animation: fade-in 160ms ease-out;
}
.modal-content[data-state='open'] {
  animation: pop-in 180ms ease-out;
}
@keyframes fade-in {
  from {
    opacity: 0;
  }
}
@keyframes pop-in {
  from {
    opacity: 0;
    transform: translateY(8px) scale(0.98);
  }
}
</style>
