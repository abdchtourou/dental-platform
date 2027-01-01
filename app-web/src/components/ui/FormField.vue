<script setup lang="ts">
/**
 * Label + control + hint + error (Figma frames 01, 02: label 14 px Medium secondary, 6 px gap, hint 12 px
 * muted). The error goes under the field in the error color (PRD section 7) and is linked to the control
 * with aria-describedby; the slot receives `id`, `describedBy` and `invalid` to wire the control.
 */
import { computed, useId } from 'vue'
import FigmaIcon from './FigmaIcon.vue'
import IconWarn from '@/assets/figma/note-warn.svg?component'

const props = defineProps<{
  label: string
  hint?: string
  error?: string | null
  optional?: boolean
}>()

const id = useId()
const hintId = `${id}-hint`
const errorId = `${id}-error`
const describedBy = computed(
  () =>
    [props.error ? errorId : null, props.hint ? hintId : null].filter(Boolean).join(' ') ||
    undefined,
)
</script>

<template>
  <div class="flex flex-col gap-1.5">
    <label :for="id" class="type-label text-secondary">
      {{ label }}
      <span v-if="optional" class="text-muted">{{ $t('common.optional') }}</span>
    </label>
    <slot :id="id" :described-by="describedBy" :invalid="!!error" />
    <p v-if="hint" :id="hintId" class="type-meta text-muted">{{ hint }}</p>
    <p
      v-if="error"
      :id="errorId"
      class="flex items-start gap-1.5 type-meta text-error"
      role="alert"
    >
      <FigmaIcon :icon="IconWarn" class="mt-0.5 size-3.5" />
      <span class="min-w-0">{{ error }}</span>
    </p>
  </div>
</template>
