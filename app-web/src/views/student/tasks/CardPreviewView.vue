<script setup lang="ts">
/**
 * The student's card as patients see it (frames 29, 30). The server shows it by itself once a task is
 * ready, and only the admins can hide it, so there is no publish button here.
 */
import { useSessionStore } from '@/stores/session'
import { useStudentCourses } from '@/composables/useStudentCourses'
import { counted } from '@/lib/plural'
import AppPill from '@/components/ui/AppPill.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import SkeletonList from '@/components/ui/SkeletonList.vue'
import TopBar from '@/components/ui/TopBar.vue'
import UserAvatar from '@/components/ui/UserAvatar.vue'

const session = useSessionStore()
const { pending, error, fetching, refetch, ready, openTasks, hidden, published } =
  useStudentCourses()

// The profile is loaded once per visit; an admin may have hidden the card since.
void session.fetchProfile().catch(() => {})
</script>

<template>
  <TopBar :title="$t('card.title')" :back="{ name: 'student-tasks' }" />
  <ErrorState v-if="error" :error="error" :retrying="fetching" @retry="refetch" />
  <SkeletonList v-else-if="pending" kind="card" :count="1" />
  <EmptyState v-else-if="ready === 0" :message="$t('tasks.cardLocked')" />
  <template v-else>
    <p class="type-supporting text-secondary">{{ $t('card.intro') }}</p>
    <div class="grid items-start gap-4 md:grid-cols-2 md:gap-6">
      <article
        class="flex min-w-0 flex-col gap-3 rounded-xl border border-soft bg-surface p-4 shadow-card"
      >
        <div class="flex items-center gap-3">
          <div class="min-w-0 flex-1">
            <h2 class="type-button break-words text-primary">{{ session.student?.full_name }}</h2>
            <p class="type-supporting text-secondary">
              {{
                [session.student?.university?.name, session.student?.university?.city]
                  .filter(Boolean)
                  .join(' · ')
              }}
            </p>
            <p class="type-supporting text-secondary">
              {{ $t('card.student', { year: session.student?.academic_year_label ?? '' }) }}
            </p>
          </div>
          <UserAvatar />
        </div>
        <template v-if="openTasks.length">
          <h3 class="type-label-strong text-secondary">{{ $t('card.tasks') }}</h3>
          <p
            v-for="task in openTasks"
            :key="task.id"
            class="flex min-h-10 items-center justify-between gap-3 rounded-xs bg-mist-2 px-3 py-2"
          >
            <span class="min-w-0 type-body text-primary">{{ task.task_name }}</span>
            <AppPill tone="succ">{{ counted('seats', task.seats_remaining) }}</AppPill>
          </p>
        </template>
      </article>
      <div class="flex min-w-0 flex-col gap-4">
        <NoteBox>{{ $t('card.note') }}</NoteBox>
        <NoteBox v-if="published" tone="ok">{{ $t('card.published') }}</NoteBox>
        <NoteBox v-else tone="warn">{{ $t(hidden ? 'card.hidden' : 'card.full') }}</NoteBox>
      </div>
    </div>
  </template>
</template>
