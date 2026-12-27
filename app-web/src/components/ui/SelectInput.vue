<script setup lang="ts">
/**
 * Select (Figma frame 02): 48 px, radius 12, value at the inline start, the 16 px chevron
 * at the inline end. Reka Select gives the listbox, keyboard support and typeahead.
 */
import {
  SelectContent,
  SelectItem,
  SelectItemText,
  SelectPortal,
  SelectRoot,
  SelectTrigger,
  SelectValue,
  SelectViewport,
} from 'reka-ui'
import FigmaIcon from './FigmaIcon.vue'
import IconChevron from '@/assets/figma/chevron-select.svg?component'

export interface SelectOption {
  value: string
  label: string
  disabled?: boolean
}

withDefaults(
  defineProps<{
    options: SelectOption[]
    id?: string
    placeholder?: string
    invalid?: boolean
    disabled?: boolean
    size?: 'md' | 'sm'
    ariaDescribedby?: string
    ariaLabel?: string
  }>(),
  { invalid: false, disabled: false, size: 'md' },
)
const model = defineModel<string | undefined>()
</script>

<template>
  <SelectRoot v-model="model" dir="rtl" :disabled="disabled">
    <SelectTrigger
      :id="id"
      :aria-invalid="invalid || undefined"
      :aria-describedby="ariaDescribedby"
      :aria-label="ariaLabel"
      :class="[
        'focus-ring flex w-full items-center justify-between gap-2 rounded-md border bg-surface px-4 type-body text-primary',
        size === 'md' ? 'h-12' : 'h-9.5',
        invalid ? 'border-error' : 'border-input',
        'disabled:cursor-not-allowed disabled:bg-mist-2 disabled:text-muted data-[placeholder]:text-placeholder',
      ]"
    >
      <SelectValue :placeholder="placeholder ?? $t('common.selectPlaceholder')" class="truncate" />
      <FigmaIcon :icon="IconChevron" class="-rotate-90 text-secondary" />
    </SelectTrigger>
    <SelectPortal>
      <SelectContent
        position="popper"
        :side-offset="4"
        class="z-[60] max-h-72 min-w-[var(--reka-select-trigger-width)] overflow-hidden rounded-md border border-soft bg-surface shadow-dialog"
      >
        <SelectViewport class="p-1">
          <SelectItem
            v-for="option in options"
            :key="option.value"
            :value="option.value"
            :disabled="option.disabled"
            class="flex cursor-pointer items-center rounded-xs px-3 py-2 type-body text-primary outline-none data-[disabled]:cursor-not-allowed data-[disabled]:text-muted data-[highlighted]:bg-mist data-[state=checked]:font-bold"
          >
            <SelectItemText>{{ option.label }}</SelectItemText>
          </SelectItem>
        </SelectViewport>
      </SelectContent>
    </SelectPortal>
  </SelectRoot>
</template>
