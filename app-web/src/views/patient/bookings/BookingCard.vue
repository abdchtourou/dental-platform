<script setup lang="ts">
/** One booking and what can be done with it now (frames 10, 15, 16, 18, 19, 20). */
import { computed } from 'vue'
import type { BookingStatus, PatientBooking } from '@/api/patient'
import { formatNumber } from '@/lib/format'
import { counted } from '@/lib/plural'
import { t } from '@/i18n'
import AppButton from '@/components/ui/AppButton.vue'
import AppPill, { type PillTone } from '@/components/ui/AppPill.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import PhoneRow from '@/components/ui/PhoneRow.vue'
import BookingSteps from './BookingSteps.vue'
import IconClock from '@/assets/figma/clock.svg?component'
import IconClose from '@/assets/figma/close.svg?component'
import IconFlag from '@/assets/figma/flag.svg?component'
import IconHeart from '@/assets/figma/heart.svg?component'

const props = defineProps<{
  booking: PatientBooking
  cancellationsLeft: number
  limit: number
  queueing?: boolean
}>()
defineEmits<{ cancel: []; report: []; queueFirst: [] }>()

const tones: Record<BookingStatus, PillTone> = {
  pending: 'warn',
  accepted: 'succ',
  done: 'brand',
  rejected: 'err',
  cancelled: 'neu',
  expired: 'neu',
}
const timeLeft = computed(() => {
  const hours = Math.floor((props.booking.seconds_left ?? 0) / 3600)
  return hours > 0 ? counted('hours', hours) : t('myBookings.lastHour')
})
const cancelled = computed(() =>
  [
    t(`myBookings.cancelledBy.${props.booking.cancelled_by === 'patient' ? 'you' : 'other'}`),
    props.booking.cancellation_reason
      ? t('bookings.reason', { reason: props.booking.cancellation_reason })
      : '',
  ]
    .filter(Boolean)
    .join(' · '),
)
</script>

<template>
  <article
    class="flex min-w-0 flex-col gap-3 rounded-xl border border-soft bg-surface p-4 shadow-card"
  >
    <div class="flex items-center gap-3">
      <div class="min-w-0 flex-1">
        <h2 class="type-notice-title break-words text-primary">{{ booking.task.task_name }}</h2>
        <p class="type-supporting break-words text-secondary">
          {{ booking.doctor.full_name }} · {{ booking.doctor.university }}
        </p>
      </div>
      <AppPill :tone="tones[booking.status]">
        {{ $t(`myBookings.status.${booking.status}`) }}
      </AppPill>
    </div>
    <BookingSteps :status="booking.status" :cancelled-by="booking.cancelled_by" />

    <NoteBox v-if="booking.status === 'pending'" tone="warn">
      <template #icon><FigmaIcon :icon="IconClock" class="mt-px size-4.5" /></template>
      {{ $t('myBookings.waiting', { name: booking.doctor.full_name, time: timeLeft }) }}
    </NoteBox>
    <template v-else-if="booking.status === 'accepted'">
      <PhoneRow
        v-if="booking.doctor.phone"
        :phone="booking.doctor.phone"
        :name="booking.doctor.full_name"
        :label="$t('myBookings.studentPhone')"
      />
      <p class="type-supporting text-secondary">
        {{ $t('myBookings.arrange', { university: booking.doctor.university }) }}
      </p>
    </template>
    <NoteBox v-else-if="booking.status === 'done'" tone="ok">
      <template #icon><FigmaIcon :icon="IconHeart" class="mt-px size-4.5" /></template>
      {{ $t('myBookings.done') }}
    </NoteBox>
    <NoteBox v-else-if="booking.status === 'rejected' && booking.rejection_reason" tone="err">
      <template #icon><FigmaIcon :icon="IconClose" class="mt-px size-4.5" /></template>
      {{ $t('bookings.reason', { reason: booking.rejection_reason }) }}
    </NoteBox>
    <NoteBox v-else-if="booking.status === 'expired'">
      <template #icon><FigmaIcon :icon="IconClock" class="mt-px size-4.5" /></template>
      {{ $t('myBookings.expired') }}
    </NoteBox>
    <p
      v-else-if="booking.status === 'cancelled'"
      class="type-supporting break-words text-secondary"
    >
      {{ cancelled }}
    </p>

    <AppButton
      v-if="booking.status === 'rejected' || booking.status === 'expired'"
      block
      size="sm"
      :to="{ name: 'patient-doctors' }"
    >
      {{ $t('myBookings.findAnother') }}
    </AppButton>
    <AppButton
      v-if="booking.can_queue_first"
      block
      size="sm"
      variant="secondary"
      :loading="queueing"
      @click="$emit('queueFirst')"
    >
      {{ $t('waitlist.first') }}
    </AppButton>
    <AppButton
      v-if="booking.can_report"
      block
      size="sm"
      variant="secondary"
      @click="$emit('report')"
    >
      <template #icon><FigmaIcon :icon="IconFlag" class="size-4.5 text-icon-brand" /></template>
      {{ $t('myBookings.report') }}
    </AppButton>
    <template v-if="booking.can_cancel">
      <AppButton block size="sm" variant="danger-soft" @click="$emit('cancel')">
        {{ $t('myBookings.cancel') }}
      </AppButton>
      <p class="type-supporting text-secondary">
        {{
          $t('myBookings.left', { n: formatNumber(cancellationsLeft), limit: formatNumber(limit) })
        }}
      </p>
    </template>
  </article>
</template>
