<script setup lang="ts">
/**
 * Inline note (PRD «Note info/warn/err/ok»). Figma frames 12 (err) and 25 (warn): radius 12,
 * padding 12/14, 13 px text, 18 px icon at the inline start. Info and ok have no icon in Figma.
 */
import FigmaIcon from './FigmaIcon.vue'
import IconWarn from '@/assets/figma/note-warn.svg?component'
import IconError from '@/assets/figma/note-error.svg?component'

export type NoteTone = 'info' | 'warn' | 'err' | 'ok'

withDefaults(defineProps<{ tone?: NoteTone; title?: string; live?: boolean }>(), {
  tone: 'info',
  live: false,
})

const toneClass: Record<NoteTone, string> = {
  info: 'bg-mist text-brand-text',
  warn: 'bg-warning-surface text-warning',
  err: 'bg-error-surface text-error',
  ok: 'bg-success-surface text-success',
}
</script>

<template>
  <div
    :class="['flex items-start gap-2.5 rounded-md px-3.5 py-3 type-supporting', toneClass[tone]]"
    :role="live ? (tone === 'err' ? 'alert' : 'status') : undefined"
  >
    <FigmaIcon v-if="tone === 'warn'" :icon="IconWarn" class="mt-px size-4.5" />
    <FigmaIcon v-else-if="tone === 'err'" :icon="IconError" class="mt-px size-4.5" />
    <div class="min-w-0 flex-1">
      <p v-if="title" class="type-notice-title">{{ title }}</p>
      <div><slot /></div>
    </div>
    <slot name="action" />
  </div>
</template>
