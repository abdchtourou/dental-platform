<script setup lang="ts">
/**
 * Search for a student who treats (frames 04, 06, 07, 11). The filters live in the address, so a result
 * can be opened and left again. The API searches by name only; treatments are found with the filters.
 */
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { keepPreviousData, useInfiniteQuery } from '@tanstack/vue-query'
import { fetchDoctors, type DoctorSearch } from '@/api/patient'
import { lastSearch } from '@/composables/useDoctor'
import { usePatientBookings } from '@/composables/usePatientBookings'
import { turnTitle, useWaitlist } from '@/composables/useWaitlist'
import { counted } from '@/lib/plural'
import { t } from '@/i18n'
import AppButton from '@/components/ui/AppButton.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import ListRow from '@/components/ui/ListRow.vue'
import SearchInput from '@/components/ui/SearchInput.vue'
import SkeletonList from '@/components/ui/SkeletonList.vue'
import StateArt from '@/components/ui/StateArt.vue'
import TopBar from '@/components/ui/TopBar.vue'
import DoctorCard from './DoctorCard.vue'
import DoctorFilters from './DoctorFilters.vue'
import NoSeats from './NoSeats.vue'
import ArtSearch from '@/assets/figma/art-search.svg?component'
import IconCalendar from '@/assets/figma/calendar.svg?component'
import IconClock from '@/assets/figma/clock.svg?component'

const route = useRoute()
const router = useRouter()
const { query: bookings, active: activeBooking } = usePatientBookings()
const { query: waitlist, standing } = useWaitlist()

const text = (value: unknown) => (typeof value === 'string' && value ? value : undefined)
const search = computed<DoctorSearch>(() => {
  const university = Number(text(route.query.university_id))
  return {
    q: text(route.query.q),
    city: text(route.query.city),
    treatment: text(route.query.treatment),
    university_id: Number.isInteger(university) && university > 0 ? university : undefined,
  }
})
const filtered = computed(() => Object.values(search.value).some((value) => value !== undefined))

function change(part: Partial<DoctorSearch>) {
  const next = { ...search.value, ...part }
  void router.replace({
    query: Object.fromEntries(
      Object.entries(next).flatMap(([key, value]) =>
        value === undefined ? [] : [[key, String(value)]],
      ),
    ),
  })
}

// Typing waits a moment, so that not every letter asks the server.
const TYPING_PAUSE = 350
const typed = ref(search.value.q ?? '')
let timer: ReturnType<typeof setTimeout> | undefined
watch(typed, (value) => {
  clearTimeout(timer)
  const q = value.trim() || undefined
  if (q !== search.value.q) timer = setTimeout(() => change({ q }), TYPING_PAUSE)
})
watch(
  () => route.query,
  (query) => {
    if (route.name !== 'patient-doctors') return
    lastSearch.value = query
    if (typed.value.trim() !== (search.value.q ?? '')) typed.value = search.value.q ?? ''
  },
  { immediate: true },
)
onBeforeUnmount(() => clearTimeout(timer))

const doctors = useInfiniteQuery({
  queryKey: ['patient', 'doctors', search],
  queryFn: ({ pageParam }) => fetchDoctors(search.value, pageParam),
  initialPageParam: 1,
  getNextPageParam: ({ meta }) => (meta.page < meta.last_page ? meta.page + 1 : undefined),
  placeholderData: keepPreviousData,
})
const results = computed(() => doctors.data.value?.pages.flatMap((page) => page.data) ?? [])
const total = computed(() => doctors.data.value?.pages[0]?.meta.total ?? 0)

/** The treatment that has no free seat. A search by name is about one student, not about a treatment. */
const missing = computed(() => {
  const { treatment, q } = search.value
  return treatment && !q ? { ...search.value, treatment } : null
})
const canWait = computed(
  () => !!bookings.data.value && !!waitlist.data.value && !activeBooking.value && !standing.value,
)
const status = computed(() => {
  const count = counted('doctors', total.value)
  return missing.value && !results.value.length
    ? t('waitlist.none.status', {
        count,
        what: turnTitle({ treatment: missing.value.treatment, city: missing.value.city ?? null }),
      })
    : `${count} · ${t('doctors.only')}`
})
</script>

<template>
  <TopBar :title="$t('doctors.title')" />
  <ListRow
    v-if="activeBooking"
    :tone="activeBooking.status === 'pending' ? 'warn' : 'plain'"
    :icon="activeBooking.status === 'pending' ? IconClock : IconCalendar"
    :title="$t(`doctors.booked.${activeBooking.status}`)"
    :meta="`${activeBooking.task.task_name} · ${activeBooking.doctor.full_name}`"
    :to="{ name: 'patient-bookings' }"
  />
  <ListRow
    v-else-if="standing"
    :tone="standing.status === 'offered' ? 'warn' : 'plain'"
    :icon="IconClock"
    :title="$t(`waitlist.row.${standing.status}`)"
    :meta="turnTitle(standing)"
    :to="{ name: 'patient-bookings' }"
  />
  <SearchInput v-model="typed" :label="$t('doctors.search')" />
  <DoctorFilters :search="search" @change="change" />

  <ErrorState
    v-if="doctors.isError.value && !results.length"
    :error="doctors.error.value"
    :retrying="doctors.isFetching.value"
    @retry="doctors.refetch()"
  />
  <SkeletonList v-else-if="doctors.isPending.value" kind="card" />
  <template v-else>
    <p role="status" class="type-supporting text-secondary">
      {{ status }}
    </p>
    <NoSeats v-if="!results.length && missing" :search="missing" :can-wait="canWait" />
    <StateArt
      v-else-if="!results.length"
      :art="ArtSearch"
      :title="$t('doctors.empty.title')"
      :body="$t(filtered ? 'doctors.empty.filtered' : 'doctors.empty.none')"
    />
    <div
      v-else
      :class="[
        'grid gap-4 transition-opacity sm:grid-cols-2 lg:grid-cols-3',
        doctors.isPlaceholderData.value ? 'opacity-60' : '',
      ]"
    >
      <DoctorCard v-for="doctor in results" :key="doctor.id" :doctor="doctor" />
    </div>
    <ErrorState
      v-if="doctors.isFetchNextPageError.value"
      :error="doctors.error.value"
      :retrying="doctors.isFetchingNextPage.value"
      @retry="doctors.fetchNextPage()"
    />
    <AppButton
      v-else-if="doctors.hasNextPage.value"
      variant="secondary"
      class="self-center"
      :loading="doctors.isFetchingNextPage.value"
      @click="doctors.fetchNextPage()"
    >
      {{ $t('doctors.showMore') }}
    </AppButton>
  </template>
</template>
