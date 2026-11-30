<script setup lang="ts">
/**
 * The 7-step university journey (Figma frames 01 and 31, 215:12557): tiles of radius 12, 6 px apart.
 * done = success surface with a ✓ circle, current = white with a brand ring and a brand number circle,
 * upcoming = mist-2 with a neutral number circle. Below it the «الخطوة التالية» bar (mist, radius 12)
 * with the next action at the inline end. Shared by Home (F5) and the university page (F1).
 */
import { formatNumber } from '@/lib/format'

export type JourneyStepState = 'done' | 'current' | 'upcoming'

export interface JourneyStep {
  key: string
  title: string
  subtitle?: string
  state: JourneyStepState
}

defineProps<{
  steps: JourneyStep[]
  title?: string
  next?: { title: string; description?: string; actionLabel?: string } | null
}>()
defineEmits<{ action: [] }>()

const tile: Record<JourneyStepState, string> = {
  done: 'bg-success-surface border-transparent',
  current: 'bg-surface border-brand shadow-[0_0_0_1px_var(--brand-primary)]',
  upcoming: 'bg-mist-2 border-transparent',
}
const circle: Record<JourneyStepState, string> = {
  done: 'bg-success text-on-success',
  current: 'bg-brand text-on-brand',
  upcoming: 'bg-neutral text-secondary',
}
</script>

<template>
  <div class="flex flex-col gap-3.5">
    <h2 v-if="title" class="type-section-title text-primary">{{ title }}</h2>
    <ol class="grid grid-cols-[repeat(auto-fit,minmax(118px,1fr))] gap-1.5">
      <li
        v-for="(step, i) in steps"
        :key="step.key"
        :aria-current="step.state === 'current' ? 'step' : undefined"
        :class="[
          'flex flex-col justify-center gap-1 rounded-md border px-3 py-2.5',
          tile[step.state],
        ]"
      >
        <span
          :class="[
            'grid size-5.5 place-items-center rounded-[11px] type-badge',
            circle[step.state],
          ]"
          aria-hidden="true"
        >
          {{ step.state === 'done' ? '✓' : formatNumber(i + 1) }}
        </span>
        <span
          :class="[
            'type-label-strong',
            step.state === 'upcoming' ? 'text-secondary' : 'text-primary',
          ]"
        >
          {{ step.title }}
          <span class="sr-only"
            >({{ $t(`journey.${step.state === 'done' ? 'done' : step.state}`) }})</span
          >
        </span>
        <span v-if="step.subtitle" class="type-meta-compact text-muted">{{ step.subtitle }}</span>
      </li>
    </ol>
    <div
      v-if="next"
      class="flex flex-wrap items-center justify-between gap-3 rounded-md bg-mist px-3.5 py-3"
    >
      <div class="min-w-0 flex-1">
        <p class="type-button text-brand-text">
          {{ $t('journey.nextStep', { title: next.title }) }}
        </p>
        <p v-if="next.description" class="type-meta text-muted">{{ next.description }}</p>
      </div>
      <slot name="action">
        <button
          v-if="next.actionLabel"
          type="button"
          class="focus-ring inline-flex h-11 items-center rounded-md border border-brand bg-brand px-5 type-button text-on-brand hover:brightness-110"
          @click="$emit('action')"
        >
          {{ next.actionLabel }}
        </button>
      </slot>
    </div>
  </div>
</template>
