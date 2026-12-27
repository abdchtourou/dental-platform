<script setup lang="ts">
/** Search field (frame 04): 44 px, the icon at the inline start. */
import FigmaIcon from './FigmaIcon.vue'
import IconSearch from '@/assets/figma/search.svg?component'

defineProps<{ label: string }>()
const model = defineModel<string>({ default: '' })
</script>

<template>
  <div class="relative">
    <FigmaIcon
      :icon="IconSearch"
      class="pointer-events-none absolute start-3 top-1/2 -translate-y-1/2 text-icon-muted"
    />
    <input
      v-model="model"
      type="search"
      :aria-label="label"
      :placeholder="label"
      class="focus-ring h-11 w-full rounded-md border border-input bg-surface ps-9.5 pe-3 type-body text-primary"
    />
  </div>
</template>
