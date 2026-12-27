<script setup lang="ts">
/** Text input (frames 01, 02): 48 px, radius 12. `ltr` is for emails, numbers and passwords. */
withDefaults(defineProps<{ invalid?: boolean; ltr?: boolean }>(), { invalid: false, ltr: false })
const model = defineModel<string>({ default: '' })
</script>

<template>
  <input
    v-model="model"
    :dir="ltr ? 'ltr' : undefined"
    :aria-invalid="invalid || undefined"
    :class="[
      'focus-ring h-12 w-full rounded-md border bg-surface px-4 type-body text-primary',
      invalid ? 'border-error' : 'border-input',
      'disabled:cursor-not-allowed disabled:bg-mist-2 disabled:text-muted',
    ]"
  />
</template>
