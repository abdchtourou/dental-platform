<script setup lang="ts">
/** Finished cases of each course (frame 40). */
import { formatNumber } from '@/lib/format'
import { t } from '@/i18n'
import { useStudentCourses, type StudentCourse } from '@/composables/useStudentCourses'
import EmptyState from '@/components/ui/EmptyState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import ProgressBar from '@/components/ui/ProgressBar.vue'
import SkeletonList from '@/components/ui/SkeletonList.vue'
import TopBar from '@/components/ui/TopBar.vue'

const { courses, pending, error, fetching, refetch } = useStudentCourses()

function details(course: StudentCourse): string {
  return [
    t('progress.cases', {
      done: formatNumber(course.done),
      total: formatNumber(course.required),
    }),
    ...course.tasks.map((task) =>
      t('progress.task', {
        name: task.name,
        done: formatNumber(task.done),
        total: formatNumber(task.required),
      }),
    ),
  ].join(' · ')
}
</script>

<template>
  <TopBar :title="$t('progress.title')" :back="{ name: 'student-home' }" />
  <p class="type-supporting text-secondary">{{ $t('progress.intro') }}</p>
  <ErrorState v-if="error" :error="error" :retrying="fetching" @retry="refetch" />
  <SkeletonList v-else-if="pending" />
  <EmptyState v-else-if="!courses.length" :message="$t('tasks.none')" />
  <template v-else>
    <ul class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
      <li
        v-for="course in courses"
        :key="course.id"
        class="flex flex-col gap-3 rounded-xl border border-soft bg-surface p-4 shadow-card"
      >
        <h2 class="type-notice-title text-primary">{{ course.name }}</h2>
        <ProgressBar :value="course.done" :max="course.required" :label="course.name" />
        <p class="type-supporting text-secondary">{{ details(course) }}</p>
      </li>
    </ul>
    <NoteBox>{{ $t('progress.note') }}</NoteBox>
  </template>
</template>
