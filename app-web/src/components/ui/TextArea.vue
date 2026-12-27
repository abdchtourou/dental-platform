<script setup lang="ts">
/** Long text (frame 24): at least 92 px, radius 12, grows with what is typed where browsers allow it. */
withDefaults(defineProps<{ invalid?: boolean }>(), { invalid: false })
const model = defineModel<string>({ default: '' })
</script>

<template>
  <textarea
    v-model="model"
    :aria-invalid="invalid || undefined"
    :class="[
      'focus-ring field-sizing-content min-h-23 w-full rounded-md border bg-surface px-4 py-3 type-body text-primary',
      invalid ? 'border-error' : 'border-input',
    ]"
  />
</template>
