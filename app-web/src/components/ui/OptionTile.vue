<script setup lang="ts">
/** A choice in its own box (Figma «Mobile / Option»): a checkbox, or a radio button within `name`. */
withDefaults(
  defineProps<{
    label: string
    type?: 'checkbox' | 'radio'
    name?: string
    value: string | number
  }>(),
  { type: 'checkbox', name: undefined },
)
const model = defineModel<unknown>()
</script>

<template>
  <label
    class="flex min-h-12 cursor-pointer items-center gap-3 rounded-xl border border-soft bg-surface px-3 py-3 type-body text-primary transition-colors hover:bg-mist-2 has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-(--focus-ring) has-checked:border-icon-brand has-checked:bg-mist-2"
  >
    <input
      v-model="model"
      :type="type"
      :name="name"
      :value="value"
      class="size-5 shrink-0 accent-brand outline-none"
    />
    <span class="min-w-0 break-words">{{ label }}</span>
  </label>
</template>
