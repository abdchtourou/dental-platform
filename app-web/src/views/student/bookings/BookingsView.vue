<script setup lang="ts">
/** Requests from patients and confirmed cases (frames 28, 32, 36–38). The tab is in the address. */
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import type { Booking } from '@/api/student'
import { useBookings } from '@/composables/useBookings'
import { useStudentCourses } from '@/composables/useStudentCourses'
import { hasMedicalAlert } from '@/lib/medical'
import { formatNumber } from '@/lib/format'
import AppButton from '@/components/ui/AppButton.vue'
import AppPill from '@/components/ui/AppPill.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import SkeletonList from '@/components/ui/SkeletonList.vue'
import StateArt from '@/components/ui/StateArt.vue'
import TopBar from '@/components/ui/TopBar.vue'
import UserAvatar from '@/components/ui/UserAvatar.vue'
import ConfirmedCard from './ConfirmedCard.vue'
import ArtEmpty from '@/assets/figma/art-empty.svg?component'
import IconChevron from '@/assets/figma/chevron-left.svg?component'
import IconClock from '@/assets/figma/clock.svg?component'

const route = useRoute()
const confirmed = computed(() => route.query.tab === 'confirmed')

const { ready, pending: coursesPending, courseOfTask } = useStudentCourses()
const pending = useBookings('pending')
const accepted = useBookings('accepted')
const done = useBookings('done')
const cancelled = useBookings('cancelled')

const counts = computed(() => pending.data.value?.counts)
const tabs = computed(() => [
  {
    key: 'pending',
    active: !confirmed.value,
    n: counts.value?.pending,
    to: { name: 'student-bookings' },
  },
  {
    key: 'confirmed',
    active: confirmed.value,
    n: counts.value && counts.value.accepted + counts.value.done,
    to: { name: 'student-bookings', query: { tab: 'confirmed' } },
  },
])

const queries = computed(() => (confirmed.value ? [accepted, done] : [pending, cancelled]))
const failed = computed(() => queries.value.find((q) => q.isError.value))
const loading = computed(() => queries.value.some((q) => q.data.value === undefined))
/** Cases still to do first, then the finished ones. */
const cases = computed(() => [
  ...(accepted.data.value?.items ?? []),
  ...(done.data.value?.items ?? []),
])
const byPatients = computed(() =>
  (cancelled.data.value?.items ?? []).filter((b) => b.cancelled_by === 'patient').slice(0, 10),
)
const what = (b: Booking) =>
  [b.task?.task_name, courseOfTask(b.task?.id)].filter(Boolean).join(' · ')
</script>

<template>
  <TopBar :title="$t(confirmed ? 'bookings.titleConfirmed' : 'bookings.title')" />
  <nav :aria-label="$t('bookings.tabs')" class="flex rounded-md bg-mist p-1">
    <RouterLink
      v-for="tab in tabs"
      :key="tab.key"
      replace
      :to="tab.to"
      :aria-current="tab.active ? 'page' : undefined"
      :class="[
        'focus-ring flex h-10 flex-1 items-center justify-center rounded-xs transition-colors md:h-9 md:max-w-44',
        tab.active ? 'bg-brand type-notice-title text-on-brand' : 'type-tab text-secondary',
      ]"
    >
      {{ $t(`bookings.${tab.key}`, { n: tab.n === undefined ? '…' : formatNumber(tab.n) }) }}
    </RouterLink>
  </nav>

  <ErrorState
    v-if="failed"
    :error="failed.error.value"
    :retrying="failed.isFetching.value"
    @retry="failed.refetch()"
  />
  <SkeletonList v-else-if="loading" kind="card" />

  <template v-else-if="confirmed">
    <StateArt
      v-if="!cases.length"
      :art="ArtEmpty"
      :title="$t('bookings.emptyConfirmed.title')"
      :body="$t('bookings.emptyConfirmed.body')"
    />
    <ul v-else class="grid items-start gap-4 md:grid-cols-2">
      <li v-for="booking in cases" :key="booking.id"><ConfirmedCard :booking="booking" /></li>
    </ul>
  </template>

  <template v-else>
    <template v-if="pending.data.value?.items.length">
      <ul class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
        <li v-for="booking in pending.data.value.items" :key="booking.id">
          <RouterLink
            :to="{ name: 'student-booking', params: { id: booking.id } }"
            class="focus-ring flex h-full items-center gap-3 rounded-xl border border-soft bg-surface p-3 shadow-card transition-colors hover:bg-mist-2"
          >
            <UserAvatar />
            <span class="flex min-w-0 flex-1 flex-col items-start gap-0.5">
              <span class="type-notice-title text-primary">{{ booking.patient?.full_name }}</span>
              <span class="type-supporting text-secondary">{{ what(booking) }}</span>
              <AppPill :tone="hasMedicalAlert(booking) ? 'err' : 'neu'">
                {{ $t(hasMedicalAlert(booking) ? 'bookings.alert' : 'bookings.noAlert') }}
              </AppPill>
            </span>
            <FigmaIcon :icon="IconChevron" class="text-icon-muted" />
          </RouterLink>
        </li>
      </ul>
      <NoteBox tone="warn">
        <template #icon><FigmaIcon :icon="IconClock" /></template>
        {{ $t('bookings.deadline') }}
      </NoteBox>
    </template>
    <StateArt
      v-else-if="!coursesPending && ready === 0"
      :art="ArtEmpty"
      :title="$t('bookings.emptyNoCard.title')"
      :body="$t('bookings.emptyNoCard.body')"
    >
      <AppButton size="sm" :to="{ name: 'student-tasks' }">
        {{ $t('bookings.emptyNoCard.action') }}
      </AppButton>
    </StateArt>
    <StateArt
      v-else
      :art="ArtEmpty"
      :title="$t('bookings.empty.title')"
      :body="$t('bookings.empty.body')"
    />

    <section v-if="byPatients.length" class="flex flex-col gap-4">
      <h2 class="type-label-strong text-secondary">{{ $t('bookings.cancelled') }}</h2>
      <ul class="grid gap-4 md:grid-cols-2">
        <li
          v-for="booking in byPatients"
          :key="booking.id"
          class="flex items-center gap-3 rounded-xl border border-soft bg-surface p-3"
        >
          <UserAvatar />
          <span class="flex min-w-0 flex-1 flex-col">
            <span class="type-notice-title text-secondary">{{ booking.patient?.full_name }}</span>
            <span class="type-supporting break-words text-muted">
              {{ booking.task?.task_name }}
              <template v-if="booking.cancellation_reason">
                · {{ $t('bookings.reason', { reason: booking.cancellation_reason }) }}
              </template>
            </span>
          </span>
          <AppPill>{{ $t('bookings.cancelledPill') }}</AppPill>
        </li>
      </ul>
    </section>
  </template>
</template>
