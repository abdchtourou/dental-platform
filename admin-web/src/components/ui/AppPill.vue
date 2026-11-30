<script setup lang="ts">
/** Status pill from Figma (frames 17, 25, 31): 26 px, dot 6 px at the inline start, 12 px Medium. */
export type PillTone = 'succ' | 'err' | 'warn' | 'neu' | 'brand'

withDefaults(defineProps<{ tone?: PillTone; dot?: boolean }>(), { tone: 'neu', dot: true })

const toneClass: Record<PillTone, { pill: string; dot: string }> = {
  succ: { pill: 'bg-success-surface text-success', dot: 'bg-success' },
  err: { pill: 'bg-error-surface text-error', dot: 'bg-error' },
  warn: { pill: 'bg-warning-surface text-warning', dot: 'bg-warning' },
  neu: { pill: 'bg-neutral text-secondary', dot: 'bg-secondary' },
  brand: { pill: 'bg-mist text-brand-text', dot: 'bg-brand' },
}
</script>

<template>
  <span
    :class="[
      'inline-flex h-6.5 shrink-0 items-center gap-1.5 rounded-full px-2.5 whitespace-nowrap type-status',
      toneClass[tone].pill,
    ]"
  >
    <span v-if="dot" :class="['size-1.5 rounded-[3px]', toneClass[tone].dot]" aria-hidden="true" />
    <slot />
  </span>
</template>
