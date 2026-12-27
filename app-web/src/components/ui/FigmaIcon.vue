<script setup lang="ts">
/**
 * Renders a Figma-exported SVG (imported with `?component`). Since F6 the files draw in `currentColor`
 * (their exported color was replaced), so every icon takes the text color of its place and follows the
 * theme: callers set it with a token class (text-brand-text, text-muted, text-teal …).
 */
import type { Component } from 'vue'

defineProps<{ icon: Component }>()
</script>

<template>
  <component :is="icon" class="figma-icon shrink-0" aria-hidden="true" focusable="false" />
</template>
