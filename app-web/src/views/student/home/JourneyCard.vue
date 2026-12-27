<script setup lang="ts">
/** «رحلتك في سين» (frame 04): finished steps are checked, the next one is bold. */
import { computed } from 'vue'
import { formatNumber } from '@/lib/format'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import IconCheck from '@/assets/figma/check.svg?component'

/** `free`: the course is (or was) opened with the free course of the term, not with a card. */
const props = defineProps<{ done: number; free: boolean }>()
const steps = computed(
  () => ['account', 'document', props.free ? 'free' : 'subscribe', 'tasks', 'bookings'] as const,
)
</script>

<template>
  <section
    class="flex min-w-0 flex-col gap-3 rounded-xl border border-soft bg-surface p-4 shadow-card"
  >
    <h2 class="type-label-strong text-primary">{{ $t('home.journey.title') }}</h2>
    <ol>
      <li
        v-for="(step, i) in steps"
        :key="step"
        class="flex items-center gap-3 py-1.5"
        :aria-current="i === done ? 'step' : undefined"
      >
        <span
          v-if="i < done"
          class="grid size-5.5 shrink-0 place-items-center rounded-full bg-success text-on-success"
        >
          <FigmaIcon :icon="IconCheck" class="size-3.5" />
        </span>
        <span
          v-else
          :class="[
            'grid size-5.5 shrink-0 place-items-center rounded-full type-nav-strong',
            i === done ? 'bg-brand text-on-brand' : 'bg-neutral text-secondary',
          ]"
          aria-hidden="true"
        >
          {{ formatNumber(i + 1) }}
        </span>
        <span
          :class="
            i === done
              ? 'type-label-strong text-primary'
              : ['type-compact', i < done ? 'text-primary' : 'text-muted']
          "
        >
          {{ $t(`home.journey.steps.${step}`) }}
          <span v-if="i < done" class="sr-only">({{ $t('home.journey.done') }})</span>
        </span>
      </li>
    </ol>
  </section>
</template>
