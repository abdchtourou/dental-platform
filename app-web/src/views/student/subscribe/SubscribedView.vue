<script setup lang="ts">
/** After choosing the courses (frame QR 12): what was opened, until when, and the next step. */
import { computed } from 'vue'
import { useStudentCourses } from '@/composables/useStudentCourses'
import { useStudentStatus } from '@/composables/useStudentStatus'
import { courseSource } from '@/lib/courseSource'
import { formatDate } from '@/lib/format'
import { counted } from '@/lib/plural'
import ActionBar from '@/components/ui/ActionBar.vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppPill from '@/components/ui/AppPill.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import ListRow from '@/components/ui/ListRow.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import SkeletonList from '@/components/ui/SkeletonList.vue'
import ArtSuccess from '@/assets/figma/art-success.svg?component'
import IconTooth from '@/assets/figma/tooth.svg?component'

const { courses, pending, error, fetching, refetch } = useStudentCourses()
/** Credits given by an admin are spent on their own page. */
const { credits } = useStudentStatus()

/** The ones just chosen, or all of them when the page is opened directly. */
const { saved } = window.history.state as { saved?: number[] }
const shown = computed(() => courses.value.filter((c) => !saved || saved.includes(c.id)))
const until = computed(() =>
  formatDate(shown.value.map((c) => c.subscription.expires_at).sort()[0]),
)
/** One course was just opened, free or with a card (launch frame 21). */
const single = computed(() => (shown.value.length === 1 ? shown.value[0] : undefined))
const body = computed(() =>
  shown.value.every((c) => c.subscription.source === 'card')
    ? 'subscribed.body'
    : 'subscribed.bodyCredits',
)
const title = computed(() => {
  if (!single.value) return 'subscribed.title'
  return single.value.subscription.source === 'free' ? 'free.done.title' : 'subscribed.cardTitle'
})
</script>

<template>
  <div class="grid items-start gap-4 pt-10 md:grid-cols-2 md:gap-6">
    <div class="flex flex-col items-center gap-3 px-4 pb-2 text-center">
      <ArtSuccess aria-hidden="true" class="shrink-0" />
      <h1 class="type-hero-title text-heading">
        {{ $t(title) }}
      </h1>
      <p v-if="shown.length" class="type-supporting text-secondary">
        {{
          single
            ? $t('free.done.body', { course: single.name, date: until })
            : $t(body, { courses: counted('materials', shown.length), date: until })
        }}
      </p>
    </div>
    <div class="flex min-w-0 flex-col gap-4">
      <ErrorState v-if="error" :error="error" :retrying="fetching" @retry="refetch" />
      <SkeletonList v-else-if="pending" />
      <ListRow
        v-for="course in shown"
        v-else
        :key="course.id"
        :icon="IconTooth"
        :title="course.name"
        :meta="counted('tasks', course.tasks.length)"
      >
        <template #end>
          <AppPill tone="succ">{{ courseSource(course.subscription.source) }}</AppPill>
        </template>
      </ListRow>
      <NoteBox v-if="credits.length">
        {{ $t('subscribe.waiting') }}
        <RouterLink :to="{ name: 'student-choose' }" class="focus-ring font-bold underline">
          {{ $t('subscribe.choose') }}
        </RouterLink>
      </NoteBox>
      <section class="flex flex-col gap-2 rounded-xl border border-soft bg-surface p-4 shadow-card">
        <h2 class="type-notice-title text-primary">{{ $t('subscribed.next') }}</h2>
        <p class="type-supporting text-secondary">{{ $t('subscribed.nextBody') }}</p>
      </section>
    </div>
  </div>
  <ActionBar>
    <AppButton block :to="{ name: 'student-tasks' }">{{ $t('subscribed.tasks') }}</AppButton>
    <AppButton block variant="secondary" :to="{ name: 'student-home' }">
      {{ $t('subscribed.home') }}
    </AppButton>
  </ActionBar>
</template>
