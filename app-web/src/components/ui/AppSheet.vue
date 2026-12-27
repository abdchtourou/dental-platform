<script setup lang="ts">
/**
 * Dialog (frame 05). Phones: a sheet at the bottom, radius 24 on top, with a handle. From 520 px: a
 * centered 420 px dialog. Esc and a click outside close it; focus stays inside (Reka).
 */
import { ref } from 'vue'
import {
  DialogContent,
  DialogDescription,
  DialogOverlay,
  DialogPortal,
  DialogRoot,
  DialogTitle,
} from 'reka-ui'

defineProps<{ title: string; description?: string; tone?: 'brand' | 'warn' | 'err' }>()
const open = defineModel<boolean>('open', { required: true })

// Focus goes to the dialog itself, so it is announced with its title and no button looks pre-selected.
const content = ref<{ $el: HTMLElement } | null>(null)
function focusContent(event: Event) {
  event.preventDefault()
  content.value?.$el.focus()
}
</script>

<template>
  <DialogRoot v-model:open="open">
    <DialogPortal>
      <DialogOverlay class="sheet-overlay fixed inset-0 z-40 bg-backdrop" />
      <div
        class="pointer-events-none fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4"
      >
        <DialogContent
          ref="content"
          dir="rtl"
          v-bind="description ? {} : { 'aria-describedby': undefined }"
          class="sheet-content pointer-events-auto flex max-h-[calc(100dvh-2rem)] w-full flex-col gap-3 overflow-y-auto rounded-t-3xl bg-surface px-5 pt-2.5 pb-[calc(1.625rem+env(safe-area-inset-bottom))] shadow-dialog focus:outline-none sm:max-w-[420px] sm:rounded-3xl sm:py-6"
          @open-auto-focus="focusContent"
        >
          <span
            class="mb-1.5 h-1 w-10 shrink-0 self-center rounded-full bg-disabled-ink sm:hidden"
            aria-hidden="true"
          />
          <div class="flex items-center gap-2.5">
            <span
              v-if="$slots.icon"
              :class="[
                'grid size-10.5 shrink-0 place-items-center rounded-md',
                tone === 'warn'
                  ? 'bg-warning-surface text-warning'
                  : tone === 'err'
                    ? 'bg-error-surface text-error'
                    : 'bg-mist text-icon-brand',
              ]"
            >
              <slot name="icon" />
            </span>
            <DialogTitle class="min-w-0 flex-1 type-dialog-title text-primary">{{
              title
            }}</DialogTitle>
          </div>
          <DialogDescription v-if="description" class="type-supporting text-secondary">{{
            description
          }}</DialogDescription>
          <slot />
        </DialogContent>
      </div>
    </DialogPortal>
  </DialogRoot>
</template>

<style scoped>
.sheet-overlay[data-state='open'] {
  animation: fade-in 160ms ease-out;
}
.sheet-content[data-state='open'] {
  animation: rise 200ms ease-out;
}
@keyframes fade-in {
  from {
    opacity: 0;
  }
}
@keyframes rise {
  from {
    opacity: 0;
    transform: translateY(24px);
  }
}
</style>
