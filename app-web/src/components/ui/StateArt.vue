<script setup lang="ts">
/** Centered picture with a title, one line of text and an action (frames 28, 38, 48). */
import type { Component } from 'vue'

defineProps<{ art: Component; title: string; body?: string }>()
</script>

<template>
  <div class="flex flex-col items-center gap-3 px-2.5 py-10 text-center">
    <component :is="art" aria-hidden="true" class="shrink-0" />
    <p class="mt-1 type-label-strong text-primary">{{ title }}</p>
    <p v-if="body" class="type-supporting text-secondary">{{ body }}</p>
    <slot />
  </div>
</template>
