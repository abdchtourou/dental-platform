<script setup lang="ts">
/**
 * Filter chips with counters (Figma frame 17, 215:8123): 36 px pills, «الكل · ٨»; the selected chip is
 * brand-filled. A single-choice group: arrow keys are not needed, each chip is a toggle button.
 */
import { formatNumber } from '@/lib/format'

export interface ChipOption {
  value: string
  label: string
  count?: number | null
}

defineProps<{ options: ChipOption[]; label: string }>()
const model = defineModel<string>({ required: true })
</script>

<template>
  <div role="group" :aria-label="label" class="flex flex-wrap items-center gap-2">
    <button
      v-for="option in options"
      :key="option.value"
      type="button"
      :aria-pressed="model === option.value"
      :class="[
        'focus-ring inline-flex h-9 items-center rounded-full border px-3.5 type-label whitespace-nowrap transition-colors',
        model === option.value
          ? 'border-brand bg-brand text-on-brand'
          : 'border-soft bg-surface text-primary hover:bg-mist-2',
      ]"
      @click="model = option.value"
    >
      {{ option.label
      }}<template v-if="option.count !== undefined && option.count !== null">
        · {{ formatNumber(option.count) }}</template
      >
    </button>
  </div>
</template>
