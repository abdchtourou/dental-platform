<script setup lang="ts">
/** File field (Figma «Mobile / Upload»): empty is dashed (frame 02), chosen is green (frame 03). */
import { computed, ref, useId } from 'vue'
import { formatFileSize } from '@/lib/format'
import FigmaIcon from './FigmaIcon.vue'
import IconUpload from '@/assets/figma/upload.svg?component'
import IconCheck from '@/assets/figma/check.svg?component'

const props = defineProps<{
  label: string
  hint: string
  chosenLabel: string
  accept: string
  error?: string | null
}>()
const model = defineModel<File | null>({ default: null })

const id = useId()
const input = ref<HTMLInputElement | null>(null)
const tone = computed(() => {
  if (props.error) return 'border-dashed border-error bg-error-surface text-error'
  return model.value
    ? 'border-success bg-success-surface text-success'
    : 'border-dashed border-input bg-mist-2 text-primary hover:bg-mist'
})

function choose(event: Event) {
  const file = (event.target as HTMLInputElement).files?.[0]
  if (file) model.value = file
  // So that choosing the same file again after an error still counts as a change.
  if (input.value) input.value.value = ''
}
</script>

<template>
  <div class="flex flex-col gap-1.5">
    <label
      :for="id"
      :class="[
        'flex cursor-pointer flex-col items-center gap-1 rounded-xl border p-4 text-center transition-colors has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-(--focus-ring)',
        tone,
      ]"
    >
      <FigmaIcon :icon="model ? IconCheck : IconUpload" class="size-5.5" />
      <span class="type-notice-title">{{ model ? chosenLabel : label }}</span>
      <span v-if="model" class="max-w-full type-supporting break-all">
        <bdi>{{ model.name }}</bdi> · {{ formatFileSize(model.size) }}
      </span>
      <span v-else class="type-supporting">{{ hint }}</span>
      <input
        :id="id"
        ref="input"
        type="file"
        class="sr-only"
        :accept="accept"
        :aria-invalid="error ? true : undefined"
        :aria-describedby="error ? `${id}-error` : undefined"
        @change="choose"
      />
    </label>
    <p v-if="error" :id="`${id}-error`" class="type-meta text-error" role="alert">{{ error }}</p>
  </div>
</template>
