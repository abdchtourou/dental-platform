<script setup lang="ts">
/** The tasks of every course (frames 23, 26): the ones to fill in, and the ones patients can book. */
import { useStudentCourses, type CourseTask } from '@/composables/useStudentCourses'
import { formatNumber } from '@/lib/format'
import { counted } from '@/lib/plural'
import { t } from '@/i18n'
import type { PillTone } from '@/components/ui/AppPill.vue'
import ActionBar from '@/components/ui/ActionBar.vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppPill from '@/components/ui/AppPill.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import SkeletonList from '@/components/ui/SkeletonList.vue'
import TopBar from '@/components/ui/TopBar.vue'
import IconChevron from '@/assets/figma/chevron-left.svg?component'
import IconEye from '@/assets/figma/eye.svg?component'

const { courses, pending, error, fetching, refetch, ready } = useStudentCourses()

function pill({ task }: CourseTask): { tone: PillTone; label: string } {
  if (!task) return { tone: 'warn', label: t('tasks.pills.empty') }
  if (task.status === 'closed' || task.seats_remaining === 0) {
    return { tone: 'neu', label: t('tasks.pills.full') }
  }
  return { tone: 'succ', label: t('tasks.pills.ready') }
}
const meta = (item: CourseTask) =>
  item.task
    ? t('tasks.needed', { patients: counted('patients', item.required) })
    : t('tasks.cap', { patients: counted('patients', item.cap) })
</script>

<template>
  <TopBar :title="$t('tasks.title')" />
  <p class="type-supporting text-secondary">{{ $t('tasks.intro') }}</p>
  <ErrorState v-if="error" :error="error" :retrying="fetching" @retry="refetch" />
  <SkeletonList v-else-if="pending" />
  <EmptyState v-else-if="!courses.length" :message="$t('tasks.none')">
    <template #action>
      <AppButton size="sm" :to="{ name: 'student-courses' }">{{
        $t('home.openWithCard')
      }}</AppButton>
    </template>
  </EmptyState>
  <template v-else>
    <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
      <section
        v-for="course in courses"
        :key="course.id"
        :aria-labelledby="`course-${course.id}`"
        class="flex min-w-0 flex-col gap-3 rounded-xl border border-soft bg-surface p-4 shadow-card"
      >
        <div class="flex items-center justify-between gap-3">
          <h2 :id="`course-${course.id}`" class="type-notice-title text-primary">
            {{ course.name }}
          </h2>
          <span class="shrink-0 type-supporting text-secondary">
            {{
              $t('tasks.ready', {
                n: formatNumber(course.ready),
                total: formatNumber(course.tasks.length),
              })
            }}
          </span>
        </div>
        <NoteBox v-if="course.subscription.held" tone="warn">{{ $t('tasks.held') }}</NoteBox>
        <RouterLink
          v-for="item in course.tasks"
          :key="item.definitionId"
          :to="{
            name: 'student-task',
            params: { subscription: course.id, definition: item.definitionId },
          }"
          class="focus-ring flex min-h-16.75 items-center gap-3 rounded-xl border border-soft bg-surface p-3 transition-colors hover:bg-mist-2"
        >
          <span class="min-w-0 flex-1">
            <span class="block type-notice-title text-primary">{{ item.name }}</span>
            <span class="block type-supporting text-secondary">{{ meta(item) }}</span>
          </span>
          <AppPill :tone="pill(item).tone">{{ pill(item).label }}</AppPill>
          <FigmaIcon :icon="IconChevron" class="text-icon-muted" />
        </RouterLink>
      </section>
    </div>
    <NoteBox>{{ $t('tasks.note') }}</NoteBox>
    <ActionBar>
      <AppButton block :disabled="ready === 0" :to="{ name: 'student-card' }">
        <template #icon><FigmaIcon :icon="IconEye" /></template>
        {{ $t('tasks.card') }}
      </AppButton>
      <p v-if="ready === 0" class="text-center type-supporting text-secondary">
        {{ $t('tasks.cardLocked') }}
      </p>
    </ActionBar>
  </template>
</template>
