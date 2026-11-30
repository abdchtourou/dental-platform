<script setup lang="ts">
/**
 * The PRD's «Toggle» as drawn in Figma frame 07 (215:5810): a mist card (radius 12, padding 12/14) with a
 * 20 px checkbox at the inline start (brand when checked), a 14 px Medium title and a 12 px muted line.
 */
import { useId } from 'vue'
import { CheckboxIndicator, CheckboxRoot } from 'reka-ui'
import FigmaIcon from './FigmaIcon.vue'
import IconCheck from '@/assets/figma/check.svg?component'

defineProps<{ title: string; description?: string; disabled?: boolean }>()
const model = defineModel<boolean>({ default: false })
const id = useId()
</script>

<template>
  <div class="flex items-center gap-3 rounded-md bg-mist-2 px-3.5 py-3">
    <CheckboxRoot
      :id="id"
      v-model="model"
      :disabled="disabled"
      :aria-describedby="description ? `${id}-desc` : undefined"
      class="focus-ring grid size-5 shrink-0 place-items-center rounded-[2px] border border-control bg-surface data-[state=checked]:border-brand data-[state=checked]:bg-brand disabled:opacity-50"
    >
      <CheckboxIndicator class="grid place-items-center text-on-brand">
        <FigmaIcon :icon="IconCheck" class="size-[17px]" />
      </CheckboxIndicator>
    </CheckboxRoot>
    <label :for="id" class="flex min-w-0 flex-1 cursor-pointer flex-col">
      <span class="type-tab text-primary">{{ title }}</span>
      <span v-if="description" :id="`${id}-desc`" class="type-meta text-muted">{{
        description
      }}</span>
    </label>
  </div>
</template>
