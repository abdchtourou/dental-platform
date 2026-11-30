<script setup lang="ts">
/** Text input (Figma frame 11): 46 px, radius 12, input border, 14 px text, placeholder color token. */
withDefaults(defineProps<{ invalid?: boolean; mono?: boolean; ltr?: boolean }>(), {
  invalid: false,
  mono: false,
  ltr: false,
})
const model = defineModel<string>({ default: '' })
</script>

<template>
  <input
    v-model="model"
    :dir="ltr ? 'ltr' : undefined"
    :aria-invalid="invalid || undefined"
    :class="[
      'focus-ring h-11.5 w-full rounded-md border bg-surface px-3.5 text-primary',
      mono ? 'type-mono-field' : 'type-body',
      ltr ? 'text-end' : '',
      invalid ? 'border-error' : 'border-input',
      'disabled:cursor-not-allowed disabled:bg-mist-2 disabled:text-muted',
    ]"
  />
</template>
