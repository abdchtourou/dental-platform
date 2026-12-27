<script setup lang="ts">
/** The patient's turn: waiting, a seat offered, or its time over (launch frames 09.2–09.4). */
import { computed } from 'vue'
import { useMutation } from '@tanstack/vue-query'
import { confirmTurn, leaveWaitlist, type WaitTurn } from '@/api/patient'
import { useRefreshPatientBookings } from '@/composables/usePatientBookings'
import { useJoinWaitlist } from '@/composables/useWaitlist'
import { useToastStore } from '@/stores/toast'
import { errorMessage } from '@/lib/errorMessage'
import { counted } from '@/lib/plural'
import { t } from '@/i18n'
import AppButton from '@/components/ui/AppButton.vue'
import AppPill, { type PillTone } from '@/components/ui/AppPill.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import IconClock from '@/assets/figma/clock.svg?component'

const props = defineProps<{ turn: WaitTurn }>()
const toast = useToastStore()
const refresh = useRefreshPatientBookings()

const tones: Record<WaitTurn['status'], PillTone> = {
  waiting: 'warn',
  offered: 'succ',
  lapsed: 'neu',
}
const who = computed(() => {
  const { doctor, city, university } = props.turn
  if (doctor) return `${doctor.full_name} · ${doctor.university}`
  return [university?.name ?? city, t('waitlist.anyStudent')].filter(Boolean).join(' · ')
})
const offer = computed(() => {
  const seconds = props.turn.seconds_left
  // The 24 hours start once the team has written to the patient.
  if (seconds === null) return t('waitlist.offeredEarly')
  const hours = Math.floor(seconds / 3600)
  return t('waitlist.offered', {
    time: hours > 0 ? counted('hours', hours) : t('myBookings.lastHour'),
  })
})

const failed = (e: unknown) => toast.error(errorMessage(e))
const confirm = useMutation({
  mutationFn: () => confirmTurn(props.turn.id),
  onSuccess: () => toast.success(t('waitlist.confirmed')),
  onError: failed,
  onSettled: () => refresh(),
})
const leave = useMutation({
  mutationFn: () => leaveWaitlist(props.turn.id),
  onSuccess: () => toast.success(t('waitlist.left')),
  onError: failed,
  onSettled: () => refresh(),
})
// The consent was given with the first turn.
const again = useJoinWaitlist({ toastErrors: true })
const busy = computed(
  () => confirm.isPending.value || leave.isPending.value || again.isPending.value,
)
function takeNew() {
  const { treatment, city, university } = props.turn
  again.mutate({ treatment, city, university_id: university?.id })
}
</script>

<template>
  <article
    class="flex min-w-0 flex-col gap-3 rounded-xl border border-soft bg-surface p-4 shadow-card"
  >
    <div class="flex items-center gap-3">
      <div class="min-w-0 flex-1">
        <h2 class="type-notice-title break-words text-primary">{{ turn.treatment }}</h2>
        <p class="type-supporting break-words text-secondary">{{ who }}</p>
      </div>
      <AppPill :tone="tones[turn.status]">{{ $t(`waitlist.status.${turn.status}`) }}</AppPill>
    </div>

    <template v-if="turn.status === 'waiting'">
      <NoteBox>
        <strong class="font-bold">{{ $t('waitlist.kept') }}</strong>
        {{ $t('waitlist.weWrite') }}
      </NoteBox>
      <AppButton
        block
        size="sm"
        variant="soft"
        :loading="leave.isPending.value"
        @click="leave.mutate()"
      >
        {{ $t('waitlist.leave') }}
      </AppButton>
      <p class="type-supporting text-secondary">{{ $t('waitlist.leaveNote') }}</p>
    </template>

    <template v-else-if="turn.status === 'offered'">
      <NoteBox tone="warn">
        <template #icon><FigmaIcon :icon="IconClock" class="mt-px size-4.5" /></template>
        {{ offer }}
      </NoteBox>
      <AppButton
        block
        size="sm"
        :loading="confirm.isPending.value"
        :disabled="busy"
        @click="confirm.mutate()"
      >
        {{ $t('waitlist.confirm') }}
      </AppButton>
      <AppButton
        block
        size="sm"
        variant="soft"
        :loading="leave.isPending.value"
        :disabled="busy"
        @click="leave.mutate()"
      >
        {{ $t('waitlist.giveUp') }}
      </AppButton>
      <p class="type-supporting text-secondary">{{ $t('waitlist.giveUpNote') }}</p>
    </template>

    <template v-else>
      <NoteBox>{{ $t('waitlist.lapsed') }}</NoteBox>
      <AppButton block size="sm" :loading="again.isPending.value" @click="takeNew">
        {{ $t('waitlist.again') }}
      </AppButton>
      <AppButton block size="sm" variant="secondary" :to="{ name: 'patient-doctors' }">
        {{ $t('myBookings.findAnother') }}
      </AppButton>
    </template>
  </article>
</template>
