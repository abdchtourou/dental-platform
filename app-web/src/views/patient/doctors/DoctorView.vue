<script setup lang="ts">
/** A student's page: what they treat now, with a booking button for each task (frames 08, 12, 13, 23). */
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import type { DoctorTask } from '@/api/patient'
import { isApiError } from '@/api/errors'
import { lastSearch, useDoctor } from '@/composables/useDoctor'
import { usePatientBookings } from '@/composables/usePatientBookings'
import { formatNumber } from '@/lib/format'
import { counted } from '@/lib/plural'
import AppButton from '@/components/ui/AppButton.vue'
import AppPill from '@/components/ui/AppPill.vue'
import AppSheet from '@/components/ui/AppSheet.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import SkeletonList from '@/components/ui/SkeletonList.vue'
import TopBar from '@/components/ui/TopBar.vue'
import DoctorHeading from '@/components/patient/DoctorHeading.vue'
import TaskPhotos from './TaskPhotos.vue'
import IconClock from '@/assets/figma/clock.svg?component'
import IconClose from '@/assets/figma/close.svg?component'
import IconTooth from '@/assets/figma/tooth.svg?component'

const route = useRoute()
const router = useRouter()
const id = computed(() => Number(route.params.id))
const doctor = useDoctor(id)
const { query: bookings, active, blocked, limit } = usePatientBookings()

const back = computed(() => ({ name: 'patient-doctors', query: lastSearch.value }))
const gone = computed(() => isApiError(doctor.error.value) && doctor.error.value.status === 404)
const canBook = computed(() => !active.value && !blocked.value)

// The page waits for the bookings: before they arrive a second booking would look possible.
const busySheet = ref(false)
const blockedSheet = ref(false)
function book(task: DoctorTask) {
  if (active.value) busySheet.value = true
  else if (blocked.value) blockedSheet.value = true
  else void router.push({ name: 'patient-book', params: { id: id.value, task: task.id } })
}
</script>

<template>
  <TopBar :title="$t('doctor.title')" :back="back" />
  <EmptyState v-if="gone" :message="$t('doctor.gone')">
    <template #action>
      <AppButton size="sm" :to="back">{{ $t('doctor.backToSearch') }}</AppButton>
    </template>
  </EmptyState>
  <div
    v-else-if="doctor.data.value && !bookings.isLoading.value"
    class="grid items-start gap-4 md:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] md:gap-6"
  >
    <section
      class="flex min-w-0 flex-col gap-3 rounded-xl border border-soft bg-surface p-4 shadow-card"
    >
      <DoctorHeading
        :name="doctor.data.value.full_name"
        :university="doctor.data.value.university"
        :treatments="$t('doctor.dentistry')"
      />
      <NoteBox>
        <strong class="font-bold">{{ $t('doctor.free') }}</strong> {{ $t('doctor.supervised') }}
      </NoteBox>
    </section>
    <div class="flex min-w-0 flex-col gap-4">
      <h2 class="type-label-strong text-secondary">{{ $t('doctor.tasks') }}</h2>
      <article
        v-for="task in doctor.data.value.tasks"
        :key="task.id"
        class="flex min-w-0 flex-col gap-3 rounded-xl border border-soft bg-surface p-4 shadow-card"
      >
        <div class="flex items-center gap-3">
          <span
            class="grid size-10.5 shrink-0 place-items-center rounded-md bg-mist text-icon-brand"
          >
            <FigmaIcon :icon="IconTooth" class="size-5" />
          </span>
          <h3 class="min-w-0 flex-1 type-notice-title break-words text-primary">
            {{ task.task_name }}
          </h3>
          <AppPill tone="succ">{{ counted('seats', task.seats_remaining) }}</AppPill>
        </div>
        <p
          v-if="task.description"
          class="type-supporting break-words whitespace-pre-line text-secondary"
        >
          {{ task.description }}
        </p>
        <TaskPhotos :task="task" />
        <AppButton
          block
          size="sm"
          :variant="canBook ? 'primary' : 'secondary'"
          :aria-label="$t('doctor.bookTask', { task: task.task_name })"
          @click="book(task)"
        >
          {{ $t('doctor.book') }}
        </AppButton>
      </article>
      <NoteBox v-if="active" tone="warn">
        <template #icon><FigmaIcon :icon="IconClock" class="mt-px size-4.5" /></template>
        {{ $t(`doctor.busy.${active.status}`) }} {{ $t('doctor.oneAtATime') }}
      </NoteBox>
    </div>
  </div>
  <ErrorState
    v-else-if="doctor.isError.value"
    :error="doctor.error.value"
    :retrying="doctor.isFetching.value"
    @retry="doctor.refetch()"
  />
  <SkeletonList v-else kind="card" :count="2" />

  <AppSheet
    v-if="active"
    v-model:open="busySheet"
    tone="warn"
    :title="$t('doctor.busySheet.title')"
    :description="
      $t(`doctor.busySheet.${active.status}`, {
        task: active.task.task_name,
        name: active.doctor.full_name,
      })
    "
  >
    <template #icon><FigmaIcon :icon="IconClock" class="size-5" /></template>
    <AppButton block :to="{ name: 'patient-bookings' }">
      {{ $t('doctor.busySheet.show') }}
    </AppButton>
    <AppButton block variant="secondary" @click="busySheet = false">
      {{ $t('doctor.ok') }}
    </AppButton>
  </AppSheet>
  <AppSheet
    v-model:open="blockedSheet"
    tone="err"
    :title="$t('doctor.blockedSheet.title')"
    :description="$t('doctor.blockedSheet.body', { n: formatNumber(limit) })"
  >
    <template #icon><FigmaIcon :icon="IconClose" class="size-5" /></template>
    <AppButton block variant="secondary" @click="blockedSheet = false">
      {{ $t('doctor.ok') }}
    </AppButton>
  </AppSheet>
</template>
