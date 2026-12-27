<script setup lang="ts">
/**
 * Choosing the free course of the term (launch frames 12.1, 12.2), or changing it before its first task
 * is published. `?course=` selects one in advance.
 */
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { chooseFreeCourse, fetchAvailableCourses } from '@/api/student'
import { useFreeCourse } from '@/composables/useFreeCourse'
import { useStudentStatus } from '@/composables/useStudentStatus'
import { errorMessage } from '@/lib/errorMessage'
import { formatDate } from '@/lib/format'
import { counted } from '@/lib/plural'
import { waitingLabel } from '@/lib/waiting'
import ActionBar from '@/components/ui/ActionBar.vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppSheet from '@/components/ui/AppSheet.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import SkeletonList from '@/components/ui/SkeletonList.vue'
import TopBar from '@/components/ui/TopBar.vue'
import IconCheck from '@/assets/figma/check.svg?component'
import IconTooth from '@/assets/figma/tooth.svg?component'

const route = useRoute()
const router = useRouter()
const queryClient = useQueryClient()
const { verified, eligibility } = useStudentStatus()
const { query: free, term, chosen, canChoose, canChange } = useFreeCourse()
const courses = useQuery({
  queryKey: ['student', 'courses'],
  queryFn: fetchAvailableCourses,
  enabled: verified,
})

const failed = computed(() =>
  [free, courses].find((q) => q.isError.value && q.data.value === undefined),
)
const loading = computed(
  () =>
    eligibility.value === undefined ||
    free.data.value === undefined ||
    (verified.value && courses.data.value === undefined),
)
const open = computed(() =>
  (courses.data.value ?? []).filter((c) => !c.already_picked || c.id === chosen.value?.course.id),
)
const until = computed(() => formatDate(term.value?.ends_at))

const selected = ref<number | null>(null)
// Selected once, when the lists arrive: a later refresh must not move the choice.
watch(
  loading,
  (busy) => {
    if (busy || selected.value !== null) return
    const wanted = Number(route.query.course)
    selected.value = open.value.find((c) => c.id === wanted)?.id ?? chosen.value?.course.id ?? null
  },
  { immediate: true },
)
const course = computed(() => open.value.find((c) => c.id === selected.value))
const unchanged = computed(() => course.value?.id === chosen.value?.course.id)

const asking = ref(false)
const choose = useMutation({
  mutationFn: (id: number) => chooseFreeCourse(id),
  onSettled: () => queryClient.invalidateQueries({ queryKey: ['student'] }),
  onSuccess: (id) => router.replace({ name: 'student-subscribed', state: { saved: [id] } }),
})
function ask() {
  choose.reset()
  asking.value = true
}
function confirm() {
  if (course.value && !choose.isPending.value) choose.mutate(course.value.id)
}
/** The choice was just made: its page is replaced, so the «already chosen» text must not flash. */
const leaving = computed(() => choose.isPending.value || choose.isSuccess.value)
</script>

<template>
  <TopBar
    :title="
      $t(leaving || !chosen ? 'free.title' : canChange ? 'free.changeTitle' : 'free.takenTitle')
    "
    :back="{ name: 'student-courses' }"
  />
  <ErrorState
    v-if="failed"
    :error="failed.error.value"
    :retrying="failed.isFetching.value"
    @retry="failed.refetch()"
  />
  <SkeletonList v-else-if="loading" :count="5" />
  <EmptyState v-else-if="!verified" :message="$t('free.afterVerification')" />
  <EmptyState v-else-if="!term" :message="$t('free.noTerm')">
    <template #action>
      <AppButton size="sm" :to="{ name: 'student-courses' }">{{ $t('free.toCourses') }}</AppButton>
    </template>
  </EmptyState>
  <EmptyState
    v-else-if="!canChoose && !canChange && !leaving"
    :message="$t('free.taken', { course: chosen?.course.name ?? '' })"
  >
    <template #action>
      <AppButton size="sm" :to="{ name: 'student-courses' }">{{ $t('free.toCourses') }}</AppButton>
    </template>
  </EmptyState>
  <EmptyState v-else-if="!open.length" :message="$t('free.none')" />
  <template v-else>
    <div class="grid items-start gap-4 md:grid-cols-2 md:gap-6">
      <div class="flex min-w-0 flex-col gap-4">
        <div class="flex items-center gap-3 rounded-xl bg-success-surface p-4">
          <span
            class="grid size-10.5 shrink-0 place-items-center rounded-md bg-surface text-success"
          >
            <FigmaIcon :icon="IconCheck" />
          </span>
          <div class="min-w-0">
            <p class="type-notice-title text-primary">{{ $t('free.banner') }}</p>
            <p class="type-supporting text-secondary">{{ $t('free.until', { date: until }) }}</p>
          </div>
        </div>
        <h2 id="free-label" class="type-notice-title text-primary">{{ $t('free.pick') }}</h2>
      </div>
      <div role="radiogroup" aria-labelledby="free-label" class="grid gap-2">
        <label
          v-for="item in open"
          :key="item.id"
          class="flex min-h-16.75 cursor-pointer items-center gap-3 rounded-xl border border-soft bg-surface px-4 py-3 transition-colors hover:bg-mist-2 has-checked:border-icon-brand has-checked:bg-mist-2 has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-(--focus-ring)"
        >
          <input
            v-model="selected"
            type="radio"
            name="free-course"
            class="size-5 shrink-0 accent-brand outline-none"
            :value="item.id"
          />
          <span class="min-w-0 flex-1">
            <span class="block type-notice-title text-primary">{{ item.name }}</span>
            <span class="block type-supporting text-muted">
              {{ counted('tasks', item.templates.length) }} ·
              {{ waitingLabel(item.waiting_patients, 'course') }}
            </span>
          </span>
        </label>
      </div>
    </div>
    <ActionBar>
      <p class="text-center type-supporting text-secondary">{{ $t('free.changeable') }}</p>
      <AppButton block :disabled="!course || unchanged" @click="ask">
        {{ $t('free.submit') }}
      </AppButton>
    </ActionBar>
    <AppSheet
      v-model:open="asking"
      :title="$t('free.confirm.title')"
      :description="$t('free.confirm.body', { course: course?.name ?? '', date: until })"
    >
      <template #icon><FigmaIcon :icon="IconTooth" /></template>
      <NoteBox v-if="choose.isError.value" tone="err" live>
        {{ errorMessage(choose.error.value) }}
      </NoteBox>
      <AppButton block :loading="leaving" @click="confirm">
        {{ $t(leaving ? 'free.confirm.sending' : 'free.confirm.yes') }}
      </AppButton>
      <AppButton block variant="secondary" :disabled="leaving" @click="asking = false">
        {{ $t('free.confirm.back') }}
      </AppButton>
    </AppSheet>
  </template>
</template>
