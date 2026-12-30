<script setup lang="ts">
/**
 * «موادي» (frames QR 06, 13, 21): the student's open courses with their end date, then the other courses
 * of the year, which a card opens, with the number of patients waiting for their tasks. «امسح بطاقة» scans
 * first; «افتحها ببطاقة» scans with that course already selected.
 */
import { computed } from 'vue'
import { useQuery } from '@tanstack/vue-query'
import { fetchAvailableCourses, type Subscription } from '@/api/student'
import { useStudentStatus } from '@/composables/useStudentStatus'
import { useFreeCourse } from '@/composables/useFreeCourse'
import { courseSource } from '@/lib/courseSource'
import { formatDate } from '@/lib/format'
import { counted } from '@/lib/plural'
import { waitingLabel } from '@/lib/waiting'
import { t } from '@/i18n'
import ActionBar from '@/components/ui/ActionBar.vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppPill, { type PillTone } from '@/components/ui/AppPill.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import ListRow from '@/components/ui/ListRow.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import SkeletonList from '@/components/ui/SkeletonList.vue'
import TopBar from '@/components/ui/TopBar.vue'
import IconQr from '@/assets/figma/qr.svg?component'
import IconTooth from '@/assets/figma/tooth.svg?component'

const { verification, subscriptions, eligibility, verified, courseSubscriptions, credits } =
  useStudentStatus()
const { term, canChoose, canChange } = useFreeCourse()
const courses = useQuery({
  queryKey: ['student', 'courses'],
  queryFn: fetchAvailableCourses,
  enabled: verified,
})

const failed = computed(() =>
  [verification, subscriptions, courses].find((q) => q.isError.value && q.data.value === undefined),
)
const loading = computed(
  () =>
    eligibility.value === undefined ||
    (verified.value &&
      (subscriptions.data.value === undefined || courses.data.value === undefined)),
)

const locked = computed(() => (courses.data.value ?? []).filter((c) => !c.already_picked))

function pill(subscription: Subscription): { tone: PillTone; label: string } {
  if (subscription.held) return { tone: 'warn', label: t('myCourses.held') }
  if (subscription.state === 'completed') return { tone: 'neu', label: t('myCourses.completed') }
  return { tone: 'succ', label: courseSource(subscription.source) }
}
/** The course page lists this year's courses only; a course from another year leads to its tasks. */
const target = (id: number) =>
  courses.data.value?.some((c) => c.id === id)
    ? { name: 'student-course', params: { id } }
    : { name: 'student-tasks' }
</script>

<template>
  <TopBar :title="$t('myCourses.title')" :back="{ name: 'student-home' }" />
  <ErrorState
    v-if="failed"
    :error="failed.error.value"
    :retrying="failed.isFetching.value"
    @retry="failed.refetch()"
  />
  <SkeletonList v-else-if="loading" :count="5" />
  <EmptyState v-else-if="!verified" :message="$t('home.catalogue.afterVerification')" />
  <template v-else>
    <template v-if="credits.length">
      <NoteBox>{{ $t('subscribe.waiting') }}</NoteBox>
      <AppButton block :to="{ name: 'student-choose' }">{{ $t('subscribe.choose') }}</AppButton>
    </template>
    <template v-if="canChoose">
      <NoteBox tone="ok" :title="$t('free.banner')">
        {{ $t('free.until', { date: formatDate(term?.ends_at) }) }}
      </NoteBox>
      <AppButton block :to="{ name: 'student-free' }">{{ $t('free.choose') }}</AppButton>
    </template>
    <section class="flex min-w-0 flex-col gap-4" aria-labelledby="my-courses">
      <h2 id="my-courses" class="type-notice-title text-primary">{{ $t('myCourses.open') }}</h2>
      <EmptyState v-if="!courseSubscriptions.length" :message="$t('myCourses.none')" />
      <ul v-else class="grid gap-3 md:grid-cols-2 lg:grid-cols-3">
        <li v-for="item in courseSubscriptions" :key="item.id">
          <ListRow
            :icon="IconTooth"
            :title="item.course?.name ?? ''"
            :meta="t('myCourses.until', { date: formatDate(item.expires_at) })"
            :to="target(item.course?.id ?? 0)"
          >
            <template #end>
              <AppPill :tone="pill(item).tone">{{ pill(item).label }}</AppPill>
            </template>
          </ListRow>
        </li>
      </ul>
      <AppButton
        v-if="canChange"
        variant="soft"
        size="sm"
        class="self-start"
        :to="{ name: 'student-free' }"
      >
        {{ $t('free.change') }}
      </AppButton>
    </section>
    <section v-if="locked.length" class="flex min-w-0 flex-col gap-4" aria-labelledby="locked">
      <h2 id="locked" class="type-notice-title text-primary">{{ $t('myCourses.others') }}</h2>
      <ul class="grid gap-3 md:grid-cols-2 lg:grid-cols-3">
        <li
          v-for="course in locked"
          :key="course.id"
          class="flex min-w-0 flex-col gap-3 rounded-xl border border-soft bg-surface p-4 shadow-card"
        >
          <div class="flex items-center justify-between gap-3">
            <h3 :id="`locked-${course.id}`" class="min-w-0 type-notice-title text-primary">
              {{ course.name }}
            </h3>
            <span class="shrink-0 type-supporting text-secondary">
              {{ $t('myCourses.locked') }}
            </span>
          </div>
          <p class="type-supporting text-secondary">
            {{ counted('tasks', course.templates.length) }} ·
            {{ waitingLabel(course.waiting_patients, 'course') }}
          </p>
          <AppButton
            block
            size="sm"
            variant="secondary"
            class="mt-auto"
            :aria-describedby="`locked-${course.id}`"
            :to="
              credits.length
                ? { name: 'student-choose' }
                : {
                    name: canChoose ? 'student-free' : 'student-subscribe',
                    query: { course: course.id },
                  }
            "
          >
            {{
              $t(
                credits.length
                  ? 'myCourses.useCredit'
                  : canChoose
                    ? 'free.chooseThis'
                    : 'myCourses.openWithCard',
              )
            }}
          </AppButton>
        </li>
      </ul>
    </section>
    <NoteBox v-else-if="courses.data.value?.length" tone="ok">{{
      $t('myCourses.allOpen')
    }}</NoteBox>
    <ActionBar v-if="locked.length && !canChoose">
      <AppButton block :to="{ name: 'student-subscribe' }">
        <template #icon><FigmaIcon :icon="IconQr" /></template>
        {{ $t('myCourses.scan') }}
      </AppButton>
    </ActionBar>
  </template>
</template>
