<script setup lang="ts">
/** The patient's bookings, newest first (frames 05, 10, 15–20), under the turn in the waiting list. */
import { computed, ref } from 'vue'
import type { PatientBooking } from '@/api/patient'
import { usePatientBookings } from '@/composables/usePatientBookings'
import { turnTitle, useJoinWaitlist, useWaitlist } from '@/composables/useWaitlist'
import AppButton from '@/components/ui/AppButton.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import SkeletonList from '@/components/ui/SkeletonList.vue'
import StateArt from '@/components/ui/StateArt.vue'
import TopBar from '@/components/ui/TopBar.vue'
import BookingCard from './BookingCard.vue'
import CancelSheet from './CancelSheet.vue'
import ReportSheet from './ReportSheet.vue'
import TurnCard from './TurnCard.vue'
import WaitSheet from '../doctors/WaitSheet.vue'
import ArtEmpty from '@/assets/figma/art-empty.svg?component'

const { query, items, limit, cancellationsLeft } = usePatientBookings()
const { query: waitlist, turn, consented } = useWaitlist()
const failed = computed(() => [query, waitlist].find((q) => q.isError.value && !q.data.value))
function retry() {
  for (const q of [query, waitlist]) if (q.isError.value) void q.refetch()
}

/** The booking a sheet is about; it stays set while the sheet closes. */
const chosen = ref<PatientBooking | null>(null)
const cancelling = ref(false)
const reporting = ref(false)
// A new number per opening, so that a sheet starts empty each time.
const opened = ref(0)
function show(booking: PatientBooking, sheet: 'cancel' | 'report') {
  chosen.value = booking
  opened.value++
  cancelling.value = sheet === 'cancel'
  reporting.value = sheet === 'report'
}

const waiting = ref(false)
const first = useJoinWaitlist({ toastErrors: true })
/** «احفظ دوري في أول القائمة»: the sheet only asks for the consent, once. */
function queueFirst(booking: PatientBooking) {
  if (consented.value) return first.mutate({ booking_id: booking.id })
  chosen.value = booking
  opened.value++
  waiting.value = true
}
</script>

<template>
  <TopBar :title="$t('nav.myBookings')" />
  <ErrorState
    v-if="failed"
    :error="failed.error.value"
    :retrying="query.isFetching.value || waitlist.isFetching.value"
    @retry="retry"
  />
  <SkeletonList
    v-else-if="query.isPending.value || waitlist.isPending.value"
    kind="card"
    :count="2"
  />
  <template v-else>
    <StateArt
      v-if="!items.length && !turn"
      :art="ArtEmpty"
      :title="$t('myBookings.empty.title')"
      :body="$t('myBookings.empty.body')"
    >
      <AppButton size="sm" :to="{ name: 'patient-doctors' }">
        {{ $t('myBookings.empty.action') }}
      </AppButton>
    </StateArt>
    <div v-else class="grid items-start gap-4 md:grid-cols-2 md:gap-6">
      <TurnCard v-if="turn" :key="`turn-${turn.id}`" :turn="turn" />
      <BookingCard
        v-for="booking in items"
        :key="booking.id"
        :booking="booking"
        :limit="limit"
        :cancellations-left="cancellationsLeft"
        :queueing="first.isPending.value"
        @cancel="show(booking, 'cancel')"
        @report="show(booking, 'report')"
        @queue-first="queueFirst(booking)"
      />
    </div>
    <NoteBox v-if="turn">{{ $t(`waitlist.notes.${turn.status}`) }}</NoteBox>
    <NoteBox v-if="items.some((b) => b.status === 'pending')">
      <strong class="font-bold">{{ $t('myBookings.weWrite') }}</strong>
      {{ $t('myBookings.ifAccepted') }}
    </NoteBox>
    <NoteBox v-else-if="items.length || !turn">{{ $t('myBookings.phones') }}</NoteBox>
  </template>
  <template v-if="chosen">
    <CancelSheet
      :key="`cancel-${opened}`"
      v-model:open="cancelling"
      :booking="chosen"
      :left="cancellationsLeft"
      :limit="limit"
    />
    <ReportSheet :key="`report-${opened}`" v-model:open="reporting" :booking="chosen" />
    <WaitSheet
      :key="`wait-${opened}`"
      v-model:open="waiting"
      :what="turnTitle({ treatment: chosen.task.task_name, city: chosen.doctor.city })"
      :request="{ booking_id: chosen.id }"
    />
  </template>
</template>
