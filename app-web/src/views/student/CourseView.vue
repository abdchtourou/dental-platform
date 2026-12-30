<script setup lang="ts">
/** A course of the student's year (frame 07), and the same once subscribed (frame 41). */
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import { useQuery } from '@tanstack/vue-query'
import { fetchAvailableCourses } from '@/api/student'
import { useSessionStore } from '@/stores/session'
import { useStudentStatus } from '@/composables/useStudentStatus'
import { useFreeCourse } from '@/composables/useFreeCourse'
import { counted } from '@/lib/plural'
import { waitingLabel } from '@/lib/waiting'
import { t } from '@/i18n'
import ActionBar from '@/components/ui/ActionBar.vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppPill from '@/components/ui/AppPill.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import ListRow from '@/components/ui/ListRow.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import SkeletonList from '@/components/ui/SkeletonList.vue'
import TopBar from '@/components/ui/TopBar.vue'
import IconTooth from '@/assets/figma/tooth.svg?component'

const route = useRoute()
const session = useSessionStore()
const { verified, credits, courseSubscriptions } = useStudentStatus()
const { canChoose } = useFreeCourse()

const courses = useQuery({
  queryKey: ['student', 'courses'],
  queryFn: fetchAvailableCourses,
  enabled: verified,
})
const course = computed(() => courses.data.value?.find((c) => c.id === Number(route.params.id)))
const details = computed(() =>
  [
    session.student?.university?.name,
    course.value?.academic_year_label,
    counted('tasks', course.value?.templates.length ?? 0),
  ]
    .filter(Boolean)
    .join(' · '),
)
/** A free course that a card took in is not free any more. */
const isFree = computed(() =>
  courseSubscriptions.value.some((s) => s.course?.id === course.value?.id && s.source === 'free'),
)
const cap = (n: number) =>
  n === 2 ? t('course.capTwo') : t('course.cap', { patients: counted('patients', n) })
</script>

<template>
  <TopBar :title="$t('course.title')" :back="{ name: 'student-home' }" />
  <EmptyState v-if="!verified" :message="$t('home.catalogue.afterVerification')" />
  <ErrorState
    v-else-if="courses.isError.value"
    :error="courses.error.value"
    :retrying="courses.isFetching.value"
    @retry="courses.refetch()"
  />
  <SkeletonList v-else-if="courses.isPending.value" />
  <EmptyState v-else-if="!course" :message="$t('course.missing')" />
  <template v-else>
    <div class="grid items-start gap-4 md:grid-cols-2 md:gap-6">
      <div class="flex min-w-0 flex-col gap-4">
        <h2 class="type-hero-title break-words text-heading">{{ course.name }}</h2>
        <p class="-mt-1 type-supporting text-secondary">{{ details }}</p>
        <p v-if="course.description" class="type-body text-secondary">{{ course.description }}</p>
        <NoteBox>{{ $t('course.note') }}</NoteBox>
      </div>
      <section v-if="course.templates.length" class="flex min-w-0 flex-col gap-4">
        <h3 class="type-label-strong text-secondary">{{ $t('course.tasks') }}</h3>
        <ListRow
          v-for="task in course.templates"
          :key="task.id"
          :icon="IconTooth"
          :title="task.task_name"
          :meta="`${cap(task.patients_per_task)} · ${waitingLabel(task.waiting_patients, 'task')}`"
        />
      </section>
    </div>
    <ActionBar>
      <AppButton v-if="course.already_picked" block variant="soft" :to="{ name: 'student-tasks' }">
        <template #icon>
          <AppPill tone="succ">
            {{ $t(isFree ? 'myCourses.free' : 'course.subscribed') }}
          </AppPill>
        </template>
        {{ $t('course.toTasks') }}
      </AppButton>
      <template v-else-if="canChoose">
        <AppButton block :to="{ name: 'student-free', query: { course: course.id } }">
          <template #icon><FigmaIcon :icon="IconTooth" /></template>
          {{ $t('free.chooseThis') }}
        </AppButton>
        <p class="text-center type-supporting text-secondary">{{ $t('free.chooseNote') }}</p>
      </template>
      <AppButton v-else-if="credits.length" block :to="{ name: 'student-choose' }">
        {{ $t('subscribe.choose') }}
      </AppButton>
      <template v-else>
        <AppButton block :to="{ name: 'student-subscribe', query: { course: course.id } }">
          {{ $t('course.openWithCard') }}
        </AppButton>
        <p class="text-center type-supporting text-secondary">{{ $t('course.after') }}</p>
      </template>
    </ActionBar>
  </template>
</template>
