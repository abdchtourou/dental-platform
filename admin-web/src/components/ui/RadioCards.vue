<script setup lang="ts">
/**
 * RadioCard group (Figma frame 16, «نوع التعامل»): mist cards with a 20 px radio at the inline start
 * (brand ring + 12 px dot when selected), a 13 px Medium title and a 12 px muted explanation.
 * Keyboard (F6): the arrow keys move AND select, like native radios (ARIA radio-group pattern); the
 * Reka group only moves the focus, so the focused value is applied here.
 */
import { nextTick, useId } from 'vue'
import { RadioGroupIndicator, RadioGroupItem, RadioGroupRoot } from 'reka-ui'
import FigmaIcon from './FigmaIcon.vue'
import IconDot from '@/assets/figma/radio-dot.svg?component'

export interface RadioCardOption {
  value: string
  title: string
  description?: string
}

defineProps<{ options: RadioCardOption[]; label: string; invalid?: boolean }>()
const model = defineModel<string | undefined>()
const id = useId()

const ARROWS = ['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight']
async function onKeydown(event: KeyboardEvent) {
  if (!ARROWS.includes(event.key)) return
  await nextTick()
  const focused = document.activeElement
  const value = focused instanceof HTMLElement ? focused.dataset.value : undefined
  if (value !== undefined && value !== model.value) model.value = value
}
</script>

<template>
  <RadioGroupRoot
    v-model="model"
    dir="rtl"
    :aria-label="label"
    :aria-invalid="invalid || undefined"
    class="flex flex-col gap-1.5"
    @keydown="onKeydown"
  >
    <div
      v-for="option in options"
      :key="option.value"
      class="flex items-center gap-3 rounded-md bg-mist-2 px-3.5 py-3"
    >
      <RadioGroupItem
        :id="`${id}-${option.value}`"
        :value="option.value"
        :data-value="option.value"
        :aria-describedby="option.description ? `${id}-${option.value}-desc` : undefined"
        class="focus-ring grid size-5 shrink-0 place-items-center rounded-full border border-control bg-surface data-[state=checked]:border-brand"
      >
        <RadioGroupIndicator class="grid place-items-center">
          <FigmaIcon :icon="IconDot" class="size-3 text-brand-text" />
        </RadioGroupIndicator>
      </RadioGroupItem>
      <label :for="`${id}-${option.value}`" class="flex min-w-0 flex-1 cursor-pointer flex-col">
        <span class="type-label text-secondary">{{ option.title }}</span>
        <span
          v-if="option.description"
          :id="`${id}-${option.value}-desc`"
          class="type-meta text-muted"
        >
          {{ option.description }}
        </span>
      </label>
    </div>
  </RadioGroupRoot>
</template>
