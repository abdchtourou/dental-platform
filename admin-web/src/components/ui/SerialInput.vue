<script setup lang="ts">
/**
 * Serial number input (Figma frame 36): IBM Plex Mono 14 px, always left-to-right inside the Arabic page.
 * Works with a barcode scanner acting as a keyboard (it types the serial and presses Enter).
 * Typed text is cleaned (spaces removed, Latin digits, upper case).
 */
import { cleanSerial } from '@/lib/serial'

withDefaults(
  defineProps<{ id?: string; invalid?: boolean; ariaDescribedby?: string; placeholder?: string }>(),
  {
    invalid: false,
  },
)
const model = defineModel<string>({ default: '' })
defineEmits<{ submit: [] }>()

function onInput(event: Event) {
  model.value = cleanSerial((event.target as HTMLInputElement).value)
}
</script>

<template>
  <input
    :id="id"
    :value="model"
    dir="ltr"
    type="text"
    inputmode="text"
    autocomplete="off"
    autocapitalize="characters"
    spellcheck="false"
    :placeholder="placeholder"
    :aria-invalid="invalid || undefined"
    :aria-describedby="ariaDescribedby"
    :class="[
      'focus-ring h-11.5 w-full min-w-[200px] rounded-md border bg-surface px-3.5 text-end type-mono-field text-primary',
      invalid ? 'border-error' : 'border-input',
    ]"
    @input="onInput"
    @keydown.enter.prevent="$emit('submit')"
  />
</template>
