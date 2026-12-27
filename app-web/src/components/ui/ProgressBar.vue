<script setup lang="ts">
/** Progress line (frames 22, 40): 8 px, neutral track, brand fill. */
import { computed } from 'vue'

const props = defineProps<{ value: number; max: number; label: string }>()
const percent = computed(() => (props.max > 0 ? Math.min(100, (props.value / props.max) * 100) : 0))
</script>

<template>
  <div
    role="progressbar"
    :aria-label="label"
    aria-valuemin="0"
    :aria-valuemax="Math.max(max, 1)"
    :aria-valuenow="value"
    class="h-2 overflow-hidden rounded-full bg-neutral"
  >
    <div class="h-full rounded-full bg-brand" :style="{ width: `${percent}%` }" />
  </div>
</template>
