<script setup lang="ts">
/**
 * Money in whole Syrian pounds. Accepts Arabic-Indic and Latin digits and group separators while typing;
 * the model is a number (or null when empty / invalid). Shows «ل.س» at the inline end and reformats
 * with Arabic-Indic digits on blur.
 */
import { ref, watch } from 'vue'
import { parseWholeNumber } from '@/lib/digits'
import { formatNumber } from '@/lib/format'

withDefaults(
  defineProps<{
    id?: string
    invalid?: boolean
    disabled?: boolean
    ariaDescribedby?: string
    placeholder?: string
  }>(),
  {
    invalid: false,
    disabled: false,
  },
)
const model = defineModel<number | null>({ default: null })
const emit = defineEmits<{ invalidInput: [text: string] }>()

const text = ref(model.value === null ? '' : formatNumber(model.value))

watch(model, (value) => {
  if (value === null) {
    if (parseWholeNumber(text.value) !== null) text.value = ''
    return
  }
  if (parseWholeNumber(text.value) !== value) text.value = formatNumber(value)
})

function onInput(event: Event) {
  text.value = (event.target as HTMLInputElement).value
  const parsed = parseWholeNumber(text.value)
  model.value = parsed
  if (parsed === null && text.value.trim() !== '') emit('invalidInput', text.value)
}

function onBlur() {
  if (model.value !== null) text.value = formatNumber(model.value)
}
</script>

<template>
  <div
    :class="[
      'flex h-11.5 items-center rounded-md border bg-surface focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-[var(--focus-ring)]',
      invalid ? 'border-error' : 'border-input',
      disabled ? 'bg-mist-2' : '',
    ]"
  >
    <input
      :id="id"
      :value="text"
      :disabled="disabled"
      :aria-invalid="invalid || undefined"
      :aria-describedby="ariaDescribedby"
      :placeholder="placeholder"
      inputmode="numeric"
      autocomplete="off"
      class="h-full min-w-0 flex-1 rounded-md bg-transparent px-3.5 type-body text-primary outline-none placeholder:text-placeholder disabled:cursor-not-allowed"
      @input="onInput"
      @blur="onBlur"
    />
    <span class="pe-3.5 type-label text-muted" aria-hidden="true">{{ $t('common.currency') }}</span>
  </div>
</template>
