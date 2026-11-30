<script setup lang="ts">
/** Empty state (Figma frame 36): white card, radius 16, 36 px vertical padding, 14 px muted centered text. */
defineProps<{ message?: string; bare?: boolean }>()
</script>

<template>
  <div
    :class="[
      'flex flex-col items-center gap-3 px-2.5 py-9 text-center',
      bare ? '' : 'rounded-xl border border-soft bg-surface shadow-card',
    ]"
  >
    <p class="type-body text-muted">
      <slot>{{ message ?? $t('states.empty') }}</slot>
    </p>
    <div v-if="$slots.action"><slot name="action" /></div>
  </div>
</template>
