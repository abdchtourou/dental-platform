<script setup lang="ts">
/**
 * Centered picture with a title, one line of text and an action (frames 28, 38, 48). `small` when more
 * content follows and should stay in sight (patient frame 07).
 */
import type { Component } from 'vue'

defineProps<{ art: Component; title: string; body?: string; small?: boolean }>()
</script>

<template>
  <div
    class="flex flex-col items-center gap-3 text-center"
    :class="small ? 'py-1' : 'px-2.5 py-10'"
  >
    <component :is="art" aria-hidden="true" class="shrink-0" :class="small ? 'size-14' : ''" />
    <p class="mt-1 type-label-strong text-primary">{{ title }}</p>
    <p v-if="body" class="type-supporting text-secondary">{{ body }}</p>
    <slot />
  </div>
</template>
