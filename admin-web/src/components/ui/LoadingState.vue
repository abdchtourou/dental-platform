<script setup lang="ts">
/** Loading state (not drawn in Figma): spinner in brand color with a muted label, announced politely. */
defineProps<{ label?: string; bare?: boolean }>()
</script>

<template>
  <div
    role="status"
    aria-live="polite"
    data-loading
    :class="[
      'flex items-center justify-center gap-2.5 px-2.5 py-9 type-body text-muted',
      bare ? '' : 'rounded-xl border border-soft bg-surface shadow-card',
    ]"
  >
    <span
      class="size-5 animate-spin rounded-full border-2 border-brand border-e-transparent"
      aria-hidden="true"
    />
    <span>{{ label ?? $t('states.loading') }}</span>
  </div>
</template>
