<script setup lang="ts">
/**
 * Choosing a course for each credit (frame 20). The server takes one course per call, so when a call
 * fails the courses before it are kept and only the rest is asked again. Credits left over wait for later.
 */
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { fetchAvailableCourses, pickCourse } from '@/api/student'
import { useStudentStatus } from '@/composables/useStudentStatus'
import { formatNumber } from '@/lib/format'
import { errorMessage } from '@/lib/errorMessage'
import { counted } from '@/lib/plural'
import ActionBar from '@/components/ui/ActionBar.vue'
import AppButton from '@/components/ui/AppButton.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import SkeletonList from '@/components/ui/SkeletonList.vue'
import TopBar from '@/components/ui/TopBar.vue'
import IconCheck from '@/assets/figma/check.svg?component'

const router = useRouter()
const queryClient = useQueryClient()
const { subscriptions, verified, credits } = useStudentStatus()
const courses = useQuery({
  queryKey: ['student', 'courses'],
  queryFn: fetchAvailableCourses,
  enabled: verified,
})

/** The card just activated; absent when the student comes back later to use what is left. */
const { serial, count } = window.history.state as { serial?: string; count?: number }

const failed = computed(() => [subscriptions, courses].find((q) => q.isError.value))
const open = computed(() => (courses.data.value ?? []).filter((c) => !c.already_picked))
const max = computed(() => Math.min(credits.value.length, open.value.length))
const chosen = ref<number[]>([])
const saved = ref<number[]>([])
const error = ref<string | null>(null)

const confirm = useMutation({
  mutationFn: async () => {
    // The credit that ends first is used first.
    const free = [...credits.value]
      .sort((a, b) => (a.expires_at ?? '').localeCompare(b.expires_at ?? ''))
      .map((s) => s.id)
    const wanted = chosen.value
    for (const course of wanted) {
      const credit = free.shift()
      if (credit === undefined) break
      await pickCourse(credit, course)
      saved.value.push(credit)
      chosen.value = chosen.value.filter((id) => id !== course)
    }
  },
  onError: (e) => (error.value = errorMessage(e)),
  onSettled: () => queryClient.invalidateQueries({ queryKey: ['student'] }),
  onSuccess: () =>
    router.replace({ name: 'student-subscribed', state: { saved: [...saved.value] } }),
})
function submit() {
  error.value = null
  confirm.mutate()
}
</script>

<template>
  <TopBar :title="$t('choose.title')" :back="{ name: 'student-home' }" />
  <ErrorState
    v-if="failed"
    :error="failed.error.value"
    :retrying="failed.isFetching.value"
    @retry="failed.refetch()"
  />
  <SkeletonList
    v-else-if="
      verified && (subscriptions.data.value === undefined || courses.data.value === undefined)
    "
    :count="5"
  />
  <template v-else-if="!credits.length && !confirm.isPending.value && !confirm.isSuccess.value">
    <EmptyState :message="$t('choose.noCredits')">
      <template #action>
        <AppButton size="sm" :to="{ name: 'student-courses' }">
          {{ $t('home.openWithCard') }}
        </AppButton>
      </template>
    </EmptyState>
  </template>
  <EmptyState v-else-if="!open.length && !confirm.isPending.value" :message="$t('choose.none')" />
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
            <p class="type-notice-title text-primary">
              {{
                count
                  ? $t('choose.valid', { courses: counted('courses', count) })
                  : $t('choose.waiting')
              }}
            </p>
            <p v-if="serial" class="type-supporting text-secondary">
              <bdi dir="ltr">{{ serial }}</bdi>
            </p>
          </div>
        </div>
        <h2 id="choose-label" class="type-notice-title text-primary">
          {{ $t('choose.pick', { courses: counted('courses', max) }) }}
          <span class="type-supporting text-muted">{{ $t('choose.from') }}</span>
        </h2>
      </div>
      <div role="group" aria-labelledby="choose-label" class="grid gap-2">
        <label
          v-for="course in open"
          :key="course.id"
          :class="[
            'flex min-h-16.75 items-center gap-3 rounded-xl border px-4 py-3 transition-colors has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-(--focus-ring)',
            chosen.includes(course.id)
              ? 'cursor-pointer border-icon-brand bg-mist-2'
              : chosen.length >= max
                ? 'border-soft bg-surface opacity-50'
                : 'cursor-pointer border-soft bg-surface hover:bg-mist-2',
          ]"
        >
          <input
            v-model="chosen"
            type="checkbox"
            class="size-5 shrink-0 accent-brand"
            :value="course.id"
            :disabled="
              confirm.isPending.value || (!chosen.includes(course.id) && chosen.length >= max)
            "
          />
          <span class="min-w-0 flex-1">
            <span class="block type-notice-title text-primary">{{ course.name }}</span>
            <span class="block type-supporting text-muted">
              {{ counted('tasks', course.templates.length) }}
            </span>
          </span>
        </label>
      </div>
    </div>
    <ActionBar>
      <NoteBox v-if="error" tone="err" live>{{ error }}</NoteBox>
      <p class="text-center type-supporting text-secondary" aria-live="polite">
        {{ $t('choose.chosen', { n: formatNumber(chosen.length), max: formatNumber(max) }) }} ·
        {{ $t('choose.final') }}
      </p>
      <AppButton
        block
        :disabled="!chosen.length"
        :loading="confirm.isPending.value"
        @click="submit"
      >
        {{ $t(confirm.isPending.value ? 'choose.submitting' : 'choose.submit') }}
      </AppButton>
    </ActionBar>
  </template>
</template>
