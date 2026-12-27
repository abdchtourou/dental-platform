<script setup lang="ts">
/**
 * Row (Figma «Mobile / List item»): icon box, title and details, an optional `end` slot (a pill, a
 * switch) and, when it leads somewhere, a chevron.
 */
import type { Component } from 'vue'
import { RouterLink, type RouteLocationRaw } from 'vue-router'
import FigmaIcon from './FigmaIcon.vue'
import IconChevron from '@/assets/figma/chevron-left.svg?component'

defineProps<{
  icon: Component
  title: string
  meta?: string
  to?: RouteLocationRaw
  tone?: 'plain' | 'warn'
}>()
</script>

<template>
  <component
    :is="to ? RouterLink : 'div'"
    :to="to"
    :class="[
      'flex min-h-17 items-center gap-3 rounded-xl border p-3',
      tone === 'warn'
        ? 'border-transparent bg-warning-surface'
        : 'border-soft bg-surface shadow-card',
      to ? 'focus-ring transition-colors' : '',
      to && tone !== 'warn' ? 'hover:bg-mist-2' : '',
    ]"
  >
    <span class="grid size-10.5 shrink-0 place-items-center rounded-md bg-mist text-icon-brand">
      <FigmaIcon :icon="icon" class="size-5" />
    </span>
    <span class="flex min-w-0 flex-1 flex-col">
      <span class="type-notice-title text-primary">{{ title }}</span>
      <span v-if="meta" class="type-supporting text-secondary">{{ meta }}</span>
    </span>
    <slot name="end" />
    <FigmaIcon v-if="to" :icon="IconChevron" class="text-icon-muted" />
  </component>
</template>
