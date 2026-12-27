<script setup lang="ts">
/** How far a booking came: sent, accepted, done; and how it ended when it didn't get there (frame 10). */
import { computed } from 'vue'
import type { BookingStatus } from '@/api/patient'
import { t } from '@/i18n'

const props = defineProps<{ status: BookingStatus; cancelledBy: string | null }>()

const reached = computed(() => ({ accepted: 2, done: 3 })[props.status as string] ?? 1)
const ending = computed(() => {
  if (props.status === 'cancelled') {
    return t(`myBookings.ended.${props.cancelledBy === 'patient' ? 'cancelled' : 'cancelledFor'}`)
  }
  return props.status === 'rejected' || props.status === 'expired'
    ? t(`myBookings.ended.${props.status}`)
    : null
})
const steps = computed(() => [
  ...['sent', 'accepted', 'done'].map((key, i) => ({
    key,
    label: t(`myBookings.steps.${key}`),
    state: i < reached.value ? 'reached' : 'open',
  })),
  ...(ending.value ? [{ key: 'ended', label: ending.value, state: 'ended' }] : []),
])
const look = {
  reached: { dot: 'bg-heading', text: 'text-primary' },
  open: { dot: 'bg-disabled-ink', text: 'text-secondary' },
  ended: { dot: 'bg-error', text: 'text-error' },
}
</script>

<template>
  <ol class="flex items-center gap-1 type-meta">
    <li
      v-for="(step, index) in steps"
      :key="step.key"
      :class="['flex min-w-0 items-center gap-1', index ? 'flex-1' : 'shrink-0']"
    >
      <span
        v-if="index"
        class="h-0.5 min-w-1.5 flex-1 rounded-full bg-neutral"
        aria-hidden="true"
      />
      <span
        :class="['size-2 shrink-0 rounded-full', look[step.state as keyof typeof look].dot]"
        aria-hidden="true"
      />
      <span :class="['whitespace-nowrap', look[step.state as keyof typeof look].text]">
        {{ step.label }}
        <span v-if="step.state === 'open'" class="sr-only">{{ $t('myBookings.notYet') }}</span>
      </span>
    </li>
  </ol>
</template>
