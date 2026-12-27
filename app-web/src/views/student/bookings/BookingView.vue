<script setup lang="ts">
/** The patient who asked for a booking (frames 33, 34): health alerts first, then accept or refuse. */
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useMutation } from '@tanstack/vue-query'
import { acceptBooking } from '@/api/student'
import { isApiError } from '@/api/errors'
import { useBookings, useRefreshBookings } from '@/composables/useBookings'
import { useStudentCourses } from '@/composables/useStudentCourses'
import { useToastStore } from '@/stores/toast'
import { errorMessage } from '@/lib/errorMessage'
import { formatNumber } from '@/lib/format'
import { hasMedicalAlert } from '@/lib/medical'
import { t, te } from '@/i18n'
import ActionBar from '@/components/ui/ActionBar.vue'
import AppButton from '@/components/ui/AppButton.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import InfoRows from '@/components/ui/InfoRows.vue'
import MedicalAlert from '@/components/ui/MedicalAlert.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import SkeletonList from '@/components/ui/SkeletonList.vue'
import TopBar from '@/components/ui/TopBar.vue'
import PhoneRow from '@/components/ui/PhoneRow.vue'
import RejectSheet from './RejectSheet.vue'

const route = useRoute()
const router = useRouter()
const toast = useToastStore()
const refresh = useRefreshBookings()
const { courseOfTask } = useStudentCourses()

// The server has no address for one booking, so it is looked up in the lists.
const lists = [useBookings('pending'), useBookings('accepted'), useBookings('done')]
const id = computed(() => Number(route.params.id))
const booking = computed(() =>
  lists.flatMap((q) => q.data.value?.items ?? []).find((b) => b.id === id.value),
)
const failed = computed(() => lists.find((q) => q.isError.value))
const loading = computed(() => lists.some((q) => q.data.value === undefined))
const waiting = computed(() => booking.value?.status === 'pending')
const back = computed(() => ({
  name: 'student-bookings',
  query: booking.value && !waiting.value ? { tab: 'confirmed' } : {},
}))

const patient = computed(() => booking.value?.patient)
const conditions = computed(() => patient.value?.medical_conditions ?? [])
const rows = computed(() => {
  const p = patient.value
  if (!p) return []
  const gender = `booking.genders.${p.gender}`
  return [
    { label: t('booking.name'), value: p.full_name ?? '' },
    {
      label: t('booking.ageGender'),
      value: [
        p.age ? t('booking.age', { n: formatNumber(p.age) }) : '',
        te(gender) ? t(gender) : '',
      ]
        .filter(Boolean)
        .join(' · '),
    },
    { label: t('booking.city'), value: p.city ?? '—' },
    {
      label: t('booking.task'),
      value: [booking.value?.task?.task_name, courseOfTask(booking.value?.task?.id)]
        .filter(Boolean)
        .join(' · '),
    },
    {
      label: t('booking.history'),
      value: p.other_conditions_note || conditions.value.join('، ') || t('booking.noHistory'),
    },
  ]
})

const error = ref<string | null>(null)
const accept = useMutation({
  mutationFn: () => acceptBooking(id.value),
  onSuccess: async () => {
    toast.success(t('booking.accepted'))
    await router.replace({ name: 'student-bookings', query: { tab: 'confirmed' } })
    void refresh()
  },
  onError: (e) => {
    error.value = errorMessage(e)
    // Cancelled by the patient, or past its 48 hours, while this page was open.
    if (isApiError(e) && !e.isNetwork) void refresh()
  },
})
const rejecting = ref(false)
async function rejected() {
  rejecting.value = false
  toast.success(t('booking.rejected'))
  await router.replace({ name: 'student-bookings' })
  void refresh()
}
</script>

<template>
  <TopBar :title="$t('booking.title')" :back="back" />
  <template v-if="booking && patient">
    <div class="grid items-start gap-4 md:grid-cols-2 md:gap-6">
      <MedicalAlert
        v-if="hasMedicalAlert(booking)"
        :conditions="conditions"
        :note="patient.other_conditions_note"
      />
      <div class="flex min-w-0 flex-col gap-4">
        <section class="rounded-xl border border-soft bg-surface p-4 shadow-card">
          <InfoRows :rows="rows" />
        </section>
        <NoteBox v-if="waiting">{{ $t('booking.phoneNote') }}</NoteBox>
        <PhoneRow
          v-else-if="patient.phone"
          :phone="patient.phone"
          :name="patient.full_name ?? ''"
        />
      </div>
    </div>
    <ActionBar v-if="waiting">
      <NoteBox v-if="error" tone="err" live>{{ error }}</NoteBox>
      <div class="flex gap-3">
        <AppButton class="flex-1" :loading="accept.isPending.value" @click="accept.mutate()">
          {{ $t(accept.isPending.value ? 'booking.accepting' : 'booking.accept') }}
        </AppButton>
        <AppButton
          variant="secondary"
          class="w-27.5"
          :disabled="accept.isPending.value"
          @click="rejecting = true"
        >
          {{ $t('booking.reject') }}
        </AppButton>
      </div>
    </ActionBar>
    <RejectSheet v-model:open="rejecting" :booking-id="id" @rejected="rejected" />
  </template>
  <ErrorState
    v-else-if="failed"
    :error="failed.error.value"
    :retrying="failed.isFetching.value"
    @retry="failed.refetch()"
  />
  <SkeletonList v-else-if="loading" kind="card" :count="1" />
  <EmptyState v-else :message="$t('booking.missing')">
    <template #action>
      <AppButton size="sm" :to="{ name: 'student-bookings' }">
        {{ $t('booking.backToList') }}
      </AppButton>
    </template>
  </EmptyState>
</template>
