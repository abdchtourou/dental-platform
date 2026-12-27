<script setup lang="ts">
/**
 * Student home (frames 04, 08, 12, 22, 31, 39): what to do next, from the account check to the first
 * bookings, and the courses of the student's year.
 */
import { computed } from 'vue'
import { useSessionStore } from '@/stores/session'
import { useStudentStatus } from '@/composables/useStudentStatus'
import { useStudentCourses } from '@/composables/useStudentCourses'
import { useFreeCourse } from '@/composables/useFreeCourse'
import { useBookings } from '@/composables/useBookings'
import { counted } from '@/lib/plural'
import AppButton from '@/components/ui/AppButton.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import ListRow from '@/components/ui/ListRow.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import SkeletonList from '@/components/ui/SkeletonList.vue'
import IconTooth from '@/assets/figma/tooth.svg?component'
import IconBell from '@/assets/figma/bell.svg?component'
import VerificationNotice from './VerificationNotice.vue'
import SubscribeCard from './SubscribeCard.vue'
import ProgressCard from './ProgressCard.vue'
import JourneyCard from './JourneyCard.vue'
import CourseCatalogue from './CourseCatalogue.vue'

const session = useSessionStore()
const { verification, subscriptions, verified, subscribed, courseSubscriptions, credits } =
  useStudentStatus()
const free = useFreeCourse()
const mine = useStudentCourses()
const pending = useBookings('pending')

const waiting = computed(() => pending.data.value?.counts.pending ?? 0)
/** Took a booking before: the steps are behind them (frame 39). */
const experienced = computed(() => {
  const counts = pending.data.value?.counts
  return counts !== undefined && counts.accepted + counts.done > 0
})

const failed = computed(() => [verification, subscriptions].find((q) => q.isError.value))
const loading = computed(
  () =>
    !failed.value &&
    // Its first answer only, a failure included: the catalogue below asks again when it appears.
    (!free.query.isFetched.value ||
      (!verified.value && verification.data.value === undefined) ||
      (verified.value && subscriptions.data.value === undefined) ||
      (subscribed.value && mine.pending.value)),
)

/** The third step is the free course, unless the student already opened a course with a card. */
const freeStep = computed(() =>
  subscribed.value
    ? courseSubscriptions.value.some((s) => s.source === 'free')
    : free.offered.value && !credits.value.length,
)
/** Steps finished so far, out of the five of the journey. */
const doneSteps = computed(() => {
  if (!verified.value) return 1
  if (!subscribed.value) return 2
  return mine.ready.value > 0 ? 4 : 3
})
</script>

<template>
  <header class="-mb-1 flex items-center gap-3 pt-2 md:pt-0">
    <div class="min-w-0 flex-1">
      <p class="type-supporting text-secondary">{{ $t('home.hello') }}</p>
      <h1 class="type-screen-title break-words text-heading">{{ session.student?.full_name }}</h1>
    </div>
    <RouterLink
      :to="{ name: 'student-courses' }"
      class="focus-ring flex h-10 shrink-0 items-center gap-2 rounded-md bg-brand px-4 type-label-strong text-on-brand transition-colors hover:brightness-110"
    >
      <FigmaIcon :icon="IconTooth" />
      {{ $t('myCourses.title') }}
    </RouterLink>
  </header>

  <ErrorState
    v-if="failed"
    :error="failed.error.value"
    :retrying="failed.isFetching.value"
    @retry="failed.refetch()"
  />
  <div v-else-if="loading" class="grid gap-4 lg:grid-cols-2">
    <SkeletonList kind="card" :count="1" />
    <SkeletonList :count="5" />
  </div>
  <div v-else class="grid items-start gap-4 lg:grid-cols-2 lg:gap-6">
    <div class="flex min-w-0 flex-col gap-4">
      <VerificationNotice
        v-if="verification.data.value"
        :status="verification.data.value"
        :free="free.offered.value"
      />

      <template v-if="credits.length">
        <NoteBox>{{ $t('subscribe.waiting') }}</NoteBox>
        <AppButton block :to="{ name: 'student-choose' }">{{ $t('subscribe.choose') }}</AppButton>
      </template>
      <SubscribeCard v-else-if="!subscribed" :free="free.offered.value" :verified="verified" />
      <ListRow
        v-if="free.canChoose.value && (subscribed || credits.length)"
        :icon="IconTooth"
        :title="$t('free.banner')"
        :meta="$t('free.choose')"
        :to="{ name: 'student-free' }"
      />

      <template v-if="subscribed">
        <ErrorState
          v-if="mine.error.value"
          :error="mine.error.value"
          :retrying="mine.fetching.value"
          @retry="mine.refetch()"
        />
        <template v-else>
          <ProgressCard :done="mine.done.value" :required="mine.required.value" />
          <ListRow
            v-if="waiting"
            :icon="IconBell"
            :title="counted('bookings', waiting)"
            :meta="$t('home.waitingBody')"
            :to="{ name: 'student-bookings' }"
          />
          <template v-else-if="mine.ready.value === 0">
            <NoteBox>{{ $t('home.prepare') }}</NoteBox>
            <AppButton block :to="{ name: 'student-tasks' }">
              {{ $t('home.prepareAction') }}
            </AppButton>
          </template>
          <NoteBox v-else-if="mine.published.value" tone="ok">{{ $t('home.published') }}</NoteBox>
          <NoteBox v-else tone="warn">
            {{ $t(mine.hidden.value ? 'card.hidden' : 'card.full') }}
          </NoteBox>
        </template>
      </template>

      <JourneyCard v-if="!experienced" :done="doneSteps" :free="freeStep" />
    </div>
    <CourseCatalogue :verified="verified" />
  </div>
</template>
