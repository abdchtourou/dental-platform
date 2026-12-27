<script setup lang="ts">
/**
 * Inline note (PRD «Note info/warn/err/ok»). Student frame 04: radius 12, padding
 * 12, 12 px text, 18 px icon at the inline start. The `icon` slot replaces the tone's own icon.
 */
import FigmaIcon from './FigmaIcon.vue'
import IconWarn from '@/assets/figma/note-warn.svg?component'
import IconInfo from '@/assets/figma/note-info.svg?component'
import IconOk from '@/assets/figma/check.svg?component'
import IconError from '@/assets/figma/note-error.svg?component'

export type NoteTone = 'info' | 'warn' | 'err' | 'ok'

withDefaults(defineProps<{ tone?: NoteTone; title?: string; live?: boolean }>(), {
  tone: 'info',
  live: false,
})

const icons = { info: IconInfo, warn: IconWarn, err: IconError, ok: IconOk }
const toneClass: Record<NoteTone, string> = {
  info: 'bg-mist text-brand-text',
  warn: 'bg-warning-surface text-warning',
  err: 'bg-error-surface text-error',
  ok: 'bg-success-surface text-success',
}
</script>

<template>
  <div
    :class="['flex items-start gap-2 rounded-md p-3 type-supporting', toneClass[tone]]"
    :role="live ? (tone === 'err' ? 'alert' : 'status') : undefined"
  >
    <slot name="icon">
      <FigmaIcon :icon="icons[tone]" class="mt-px size-4.5" />
    </slot>
    <div class="min-w-0 flex-1">
      <p v-if="title" class="type-notice-title">{{ title }}</p>
      <div><slot /></div>
    </div>
    <slot name="action" />
  </div>
</template>
