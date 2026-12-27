<script setup lang="ts">
/**
 * «كتالوج المواد» (frame 04): the courses of the student's university and year. The API answers verified
 * students only, so before that the section says when the courses will appear.
 */
import { computed, ref, toRef } from 'vue'
import { useQuery } from '@tanstack/vue-query'
import { fetchAvailableCourses, type AvailableCourse } from '@/api/student'
import { useFreeCourse } from '@/composables/useFreeCourse'
import { useSessionStore } from '@/stores/session'
import { counted } from '@/lib/plural'
import SearchInput from '@/components/ui/SearchInput.vue'
import ListRow from '@/components/ui/ListRow.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import SkeletonList from '@/components/ui/SkeletonList.vue'
import AppPill from '@/components/ui/AppPill.vue'
import IconTooth from '@/assets/figma/tooth.svg?component'

const props = defineProps<{ verified: boolean }>()

const session = useSessionStore()
const place = computed(() =>
  [session.student?.university?.name, session.student?.academic_year_label]
    .filter(Boolean)
    .join(' · '),
)

const courses = useQuery({
  queryKey: ['student', 'courses'],
  queryFn: fetchAvailableCourses,
  enabled: toRef(props, 'verified'),
})
const { chosen } = useFreeCourse()
const freeId = computed(() => chosen.value?.course.id)
const search = ref('')
const shown = computed(() => {
  const term = search.value.trim()
  return (courses.data.value ?? []).filter((c) => c.name.includes(term))
})

function meta(course: AvailableCourse): string {
  return [counted('tasks', course.templates.length), course.academic_year_label]
    .filter(Boolean)
    .join(' · ')
}
</script>

<template>
  <section class="flex min-w-0 flex-col gap-4" aria-labelledby="catalogue-title">
    <div class="flex flex-wrap items-center justify-between gap-x-2.5">
      <h2 id="catalogue-title" class="type-label-strong text-secondary">
        {{ $t('home.catalogue.title') }}
      </h2>
      <p class="type-supporting text-secondary">{{ place }}</p>
    </div>
    <EmptyState v-if="!verified" :message="$t('home.catalogue.afterVerification')" />
    <SkeletonList v-else-if="courses.isPending.value" :count="5" />
    <ErrorState
      v-else-if="courses.isError.value"
      :error="courses.error.value"
      :retrying="courses.isFetching.value"
      @retry="courses.refetch()"
    />
    <EmptyState v-else-if="!courses.data.value?.length" :message="$t('home.catalogue.empty')" />
    <template v-else>
      <SearchInput v-model="search" :label="$t('home.catalogue.search')" />
      <EmptyState v-if="!shown.length" :message="$t('home.catalogue.noMatch')" />
      <ul v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-1">
        <li v-for="course in shown" :key="course.id">
          <ListRow
            :icon="IconTooth"
            :title="course.name"
            :meta="meta(course)"
            :to="{ name: 'student-course', params: { id: course.id } }"
          >
            <template v-if="course.already_picked" #end>
              <AppPill tone="succ">
                {{ $t(freeId === course.id ? 'myCourses.free' : 'course.subscribed') }}
              </AppPill>
            </template>
          </ListRow>
        </li>
      </ul>
    </template>
  </section>
</template>
