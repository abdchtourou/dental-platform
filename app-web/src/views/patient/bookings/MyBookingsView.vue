<script setup lang="ts">
/** The patient's bookings, newest first (frames 05, 10, 15–20). */
import { ref } from 'vue'
import type { PatientBooking } from '@/api/patient'
import { usePatientBookings } from '@/composables/usePatientBookings'
import AppButton from '@/components/ui/AppButton.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import SkeletonList from '@/components/ui/SkeletonList.vue'
import StateArt from '@/components/ui/StateArt.vue'
import TopBar from '@/components/ui/TopBar.vue'
import BookingCard from './BookingCard.vue'
import CancelSheet from './CancelSheet.vue'
import ReportSheet from './ReportSheet.vue'
import ArtEmpty from '@/assets/figma/art-empty.svg?component'

const { query, items, limit, cancellationsLeft } = usePatientBookings()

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
</script>

<template>
  <TopBar :title="$t('nav.myBookings')" />
  <ErrorState
    v-if="query.isError.value && !query.data.value"
    :error="query.error.value"
    :retrying="query.isFetching.value"
    @retry="query.refetch()"
  />
  <SkeletonList v-else-if="query.isPending.value" kind="card" :count="2" />
  <template v-else>
    <StateArt
      v-if="!items.length"
      :art="ArtEmpty"
      :title="$t('myBookings.empty.title')"
      :body="$t('myBookings.empty.body')"
    >
      <AppButton size="sm" :to="{ name: 'patient-doctors' }">
        {{ $t('myBookings.empty.action') }}
      </AppButton>
    </StateArt>
    <div v-else class="grid items-start gap-4 md:grid-cols-2 md:gap-6">
      <BookingCard
        v-for="booking in items"
        :key="booking.id"
        :booking="booking"
        :limit="limit"
        :cancellations-left="cancellationsLeft"
        @cancel="show(booking, 'cancel')"
        @report="show(booking, 'report')"
      />
    </div>
    <NoteBox>{{ $t('myBookings.phones') }}</NoteBox>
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
  </template>
</template>
