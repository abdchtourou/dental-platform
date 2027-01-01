<script setup lang="ts">
/** Last look before a booking is sent, with what the student will see of the patient (frames 09, 21). */
import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useMutation } from '@tanstack/vue-query'
import { createBooking } from '@/api/patient'
import { isApiError } from '@/api/errors'
import { createIdempotencyKey } from '@/api/idempotency'
import { useDoctor } from '@/composables/useDoctor'
import { usePatientBookings, useRefreshPatientBookings } from '@/composables/usePatientBookings'
import { useSessionStore } from '@/stores/session'
import { useToastStore } from '@/stores/toast'
import { errorMessage } from '@/lib/errorMessage'
import { formatNumber } from '@/lib/format'
import { t } from '@/i18n'
import ActionBar from '@/components/ui/ActionBar.vue'
import AppButton from '@/components/ui/AppButton.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import InfoRows from '@/components/ui/InfoRows.vue'
import MedicalAlert from '@/components/ui/MedicalAlert.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import SkeletonList from '@/components/ui/SkeletonList.vue'
import TopBar from '@/components/ui/TopBar.vue'
import IconCalendar from '@/assets/figma/calendar.svg?component'

const route = useRoute()
const router = useRouter()
const session = useSessionStore()
const toast = useToastStore()
const refresh = useRefreshPatientBookings()
const { query: bookings, limit, cancellationsLeft } = usePatientBookings()

const id = computed(() => Number(route.params.id))
const doctor = useDoctor(id)
const back = computed(() => ({ name: 'patient-doctor', params: { id: id.value } }))
const task = computed(() =>
  doctor.data.value?.tasks.find((item) => item.id === Number(route.params.task)),
)
const gone = computed(
  () =>
    (doctor.data.value && !task.value) ||
    (isApiError(doctor.error.value) && doctor.error.value.status === 404),
)
const rows = computed(() => {
  const d = doctor.data.value
  if (!d || !task.value) return []
  return [
    { label: t('book.task'), value: task.value.task_name },
    { label: t('book.doctor'), value: d.full_name },
    { label: t('book.university'), value: `${d.university.name} · ${d.university.city}` },
  ]
})

const patient = computed(() => session.patient)
const conditions = computed(() => patient.value?.conditions.map((c) => c.name) ?? [])

// The same key on every try: if the first request arrived but its answer was lost, nothing is booked twice.
const key = createIdempotencyKey()
const send = useMutation({
  mutationFn: () => createBooking(Number(route.params.task), key.current()),
  onSuccess: async () => {
    toast.success(t('book.sent'))
    await refresh()
    await router.replace({ name: 'patient-bookings' })
  },
  onError: (e) => {
    // The server refused: a later try is a new request. The seats or the bookings changed meanwhile.
    if (isApiError(e) && e.status >= 400 && e.status < 500) {
      key.reset()
      void refresh()
    }
  },
})
</script>

<template>
  <TopBar :title="$t('book.title')" :back="back" />
  <EmptyState v-if="gone && !send.isPending.value" :message="$t('book.gone')">
    <template #action>
      <AppButton size="sm" :to="{ name: 'patient-doctors' }">
        {{ $t('doctor.backToSearch') }}
      </AppButton>
    </template>
  </EmptyState>
  <template v-else-if="doctor.data.value && patient">
    <div class="flex flex-col items-center gap-3 pt-2 text-center">
      <span class="grid size-24 place-items-center rounded-full bg-mist text-icon-brand">
        <IconCalendar class="size-10" aria-hidden="true" />
      </span>
      <h2 class="type-hero-title text-heading md:type-page-title">{{ $t('book.heading') }}</h2>
    </div>
    <div class="grid items-start gap-4 md:grid-cols-2 md:gap-6">
      <div class="flex min-w-0 flex-col gap-4">
        <section class="rounded-xl border border-soft bg-surface p-4 shadow-card">
          <InfoRows :rows="rows" />
        </section>
        <NoteBox tone="warn" class="max-md:hidden">{{ $t('book.rules') }}</NoteBox>
      </div>
      <div class="flex min-w-0 flex-col gap-4">
        <h2 class="type-label-strong text-secondary">{{ $t('book.seen') }}</h2>
        <section
          class="flex min-w-0 flex-col gap-3 rounded-xl border border-soft bg-surface p-4 shadow-card"
        >
          <div class="flex items-center justify-between gap-3">
            <h3 class="min-w-0 type-notice-title break-words text-primary">
              {{ patient.full_name }}
            </h3>
            <p class="shrink-0 type-supporting text-secondary">
              {{ $t('booking.age', { n: formatNumber(patient.age) }) }} ·
              {{ $t(`booking.genders.${patient.gender}`) }}
            </p>
          </div>
          <MedicalAlert
            v-if="conditions.length || patient.other_conditions_note"
            :conditions="conditions"
            :note="patient.other_conditions_note"
          />
          <p v-else class="type-supporting text-secondary">{{ $t('patientAccount.none') }}</p>
          <p class="type-supporting text-secondary">{{ $t('book.phone') }}</p>
        </section>
        <NoteBox tone="warn" class="md:hidden">{{ $t('book.rules') }}</NoteBox>
        <p v-if="bookings.data.value" class="type-supporting text-secondary">
          {{
            $t('book.cancelling', {
              limit: formatNumber(limit),
              n: formatNumber(cancellationsLeft),
            })
          }}
        </p>
      </div>
    </div>
    <ActionBar>
      <NoteBox v-if="send.isError.value" tone="err" :title="$t('book.failed')" live>
        {{ errorMessage(send.error.value) }}
      </NoteBox>
      <div class="flex gap-3">
        <AppButton class="flex-1" :loading="send.isPending.value" @click="send.mutate()">
          {{ $t(send.isPending.value ? 'book.sending' : 'book.confirm') }}
        </AppButton>
        <AppButton variant="secondary" class="w-25" :to="back" :disabled="send.isPending.value">
          {{ $t('book.cancel') }}
        </AppButton>
      </div>
    </ActionBar>
  </template>
  <ErrorState
    v-else-if="doctor.isError.value"
    :error="doctor.error.value"
    :retrying="doctor.isFetching.value"
    @retry="doctor.refetch()"
  />
  <SkeletonList v-else kind="card" :count="2" />
</template>
