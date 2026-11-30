<script setup lang="ts">
/**
 * Buttons from Figma: primary (brand), secondary (white, input border), soft (mist, brand text),
 * danger (error; not in Figma, used only for confirmations of destructive actions), danger-soft
 * (frame 27, «تعطيل الدفعة»), success-soft (frame 41, «قبول وتوثيق»).
 * md = 44 px / radius 12 (frames 11, 17), sm = 36 px / radius 10 (table actions, frame 17).
 * The icon slot renders at the inline start, as in the frames.
 */
import { computed } from 'vue'
import { RouterLink, type RouteLocationRaw } from 'vue-router'

const props = withDefaults(
  defineProps<{
    variant?: 'primary' | 'secondary' | 'soft' | 'danger' | 'danger-soft' | 'success-soft'
    size?: 'md' | 'sm'
    type?: 'button' | 'submit'
    disabled?: boolean
    loading?: boolean
    block?: boolean
    to?: RouteLocationRaw
  }>(),
  { variant: 'primary', size: 'md', type: 'button', disabled: false, loading: false, block: false },
)

const classes = computed(() => [
  'focus-ring inline-flex shrink-0 items-center justify-center gap-1.5 border whitespace-nowrap transition-colors',
  'disabled:cursor-not-allowed disabled:opacity-55 aria-disabled:cursor-not-allowed aria-disabled:opacity-55',
  props.size === 'md' ? 'h-11 rounded-md px-5 type-button' : 'h-9 rounded-sm px-3.5 type-button-sm',
  props.block ? 'w-full' : '',
  {
    primary: 'border-brand bg-brand text-on-brand hover:brightness-110',
    secondary: 'border-input bg-surface text-primary hover:bg-mist-2',
    soft: 'border-transparent bg-mist text-brand-text hover:brightness-97',
    danger: 'border-error bg-error text-on-error hover:brightness-110',
    // «تعطيل الدفعة» in frame 27: error surface, error text.
    'danger-soft': 'border-transparent bg-error-surface text-error hover:brightness-97',
    // «قبول وتوثيق» in frame 41: success surface, success text.
    'success-soft': 'border-transparent bg-success-surface text-success hover:brightness-97',
  }[props.variant],
])
</script>

<template>
  <RouterLink v-if="to && !disabled" :to="to" :class="classes">
    <slot name="icon" />
    <slot />
  </RouterLink>
  <button
    v-else
    :type="type"
    :class="classes"
    :disabled="disabled || loading"
    :aria-busy="loading || undefined"
  >
    <span
      v-if="loading"
      class="size-4 animate-spin rounded-full border-2 border-current border-e-transparent"
      aria-hidden="true"
    />
    <slot v-else name="icon" />
    <slot />
  </button>
</template>
