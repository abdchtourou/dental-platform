<script setup lang="ts">
/**
 * KPI card (Figma frame 01): radius 14, padding 18/20, label 13 px secondary with an 18 px icon
 * (brand/secondary) at the inline start, value 26 px ExtraBold and an optional muted unit.
 */
import type { Component } from 'vue'
import FigmaIcon from './FigmaIcon.vue'

defineProps<{ label: string; value: string; unit?: string; icon?: Component; loading?: boolean }>()
defineSlots<{ icon?: () => unknown; default?: () => unknown }>()
</script>

<template>
  <div
    class="flex flex-col gap-2.5 rounded-lg border border-soft bg-surface px-5 py-4.5 shadow-card"
  >
    <div class="flex items-center gap-2">
      <slot name="icon"><FigmaIcon v-if="icon" :icon="icon" class="size-4.5 text-teal" /></slot>
      <span class="type-supporting text-secondary">{{ label }}</span>
    </div>
    <p v-if="loading" class="h-10 w-24 animate-pulse rounded-xs bg-neutral" aria-hidden="true" />
    <p v-else class="text-heading">
      <span class="type-metric-lg">{{ value }}</span>
      <span v-if="unit" class="ms-1 type-label text-muted">{{ unit }}</span>
    </p>
    <slot />
  </div>
</template>
