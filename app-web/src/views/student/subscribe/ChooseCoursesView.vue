<script setup lang="ts">
/**
 * Picking the courses of a card just scanned (frames QR 09–11, QR 22): exactly as many as it opens, all in
 * one call, which is what uses the card. Without a card the page spends credits given by an admin: any
 * number of them, one call each, so a failure keeps the courses before it.
 */
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import {
  activateCard,
  fetchAvailableCourses,
  pickCourse,
  type AvailableCourse,
} from '@/api/student'
import { isApiError } from '@/api/errors'
import { useStudentStatus } from '@/composables/useStudentStatus'
import { useScannedCard } from '@/composables/useScannedCard'
import { courseSource } from '@/lib/courseSource'
import { formatNumber } from '@/lib/format'
import { errorMessage } from '@/lib/errorMessage'
import { counted } from '@/lib/plural'
import { waitingLabel } from '@/lib/waiting'
import { t, te } from '@/i18n'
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
const { subscriptions, verified, credits, courseSubscriptions } = useStudentStatus()
const courses = useQuery({
  queryKey: ['student', 'courses'],
  queryFn: fetchAvailableCourses,
  enabled: verified,
})

const scanned = useScannedCard()
/** Kept for the whole visit, so nothing jumps while the page is being left. */
const card = scanned.value
onBeforeUnmount(() => (scanned.value = null))
const freeId = card?.checked.free_course_id ?? null

const failed = computed(() =>
  [subscriptions, courses].find((q) => q.isError.value && q.data.value === undefined),
)
const loading = computed(
  () =>
    verified.value && (subscriptions.data.value === undefined || courses.data.value === undefined),
)

const isFree = (c: AvailableCourse) => c.id === freeId
const open = computed(() => {
  const list = courses.data.value ?? []
  return [...list.filter((c) => !c.already_picked && !isFree(c)), ...list.filter(isFree)]
})
/** Shown so the student sees the whole year; the card does not count them. */
const taken = computed(() =>
  (courses.data.value ?? []).filter((c) => c.already_picked && !isFree(c)),
)
const source = (id: number) =>
  courseSource(courseSubscriptions.value.find((s) => s.course?.id === id)?.source ?? 'card')

const max = computed(() =>
  card ? card.checked.course_count : Math.min(credits.value.length, open.value.length),
)
const chosen = ref<number[]>([])
const complete = computed(() =>
  card ? chosen.value.length === max.value : chosen.value.length > 0,
)
// Once, when the list arrives: a later refresh must not move the choice.
const stop = watch(
  loading,
  (busy) => {
    if (busy || !card) return
    if (freeId !== null) chosen.value = open.value.map((c) => c.id)
    else if (open.value.some((c) => c.id === card.course)) chosen.value = [card.course!]
    queueMicrotask(() => stop())
  },
  { immediate: true },
)

const saved = ref<number[]>([])
const error = ref<string | null>(null)

async function spendCredits() {
  // The credit that ends first is used first.
  const free = [...credits.value]
    .sort((a, b) => (a.expires_at ?? '').localeCompare(b.expires_at ?? ''))
    .map((s) => s.id)
  for (const course of [...chosen.value]) {
    const credit = free.shift()
    if (credit === undefined) break
    await pickCourse(credit, course)
    saved.value.push(credit)
    chosen.value = chosen.value.filter((id) => id !== course)
  }
}
/** The answer of an earlier try was lost: the server says the courses are open already. */
async function openedBefore(e: unknown): Promise<number[] | null> {
  if (!isApiError(e) || !e.isConflict) return null
  await subscriptions.refetch()
  const ids = chosen.value.flatMap(
    (id) =>
      courseSubscriptions.value.find((s) => s.course?.id === id && s.source === 'card')?.id ?? [],
  )
  return ids.length === chosen.value.length ? ids : null
}

const confirm = useMutation({
  mutationFn: async () => {
    if (!card) return spendCredits()
    try {
      saved.value = await activateCard(card.card, chosen.value)
    } catch (e) {
      const before = await openedBefore(e)
      if (!before) throw e
      saved.value = before
    }
  },
  onError: (e) => {
    const key = isApiError(e) ? `scan.errors.${e.code}` : ''
    error.value = te(key) && key !== 'scan.errors.UNIVERSITY_WRONG' ? t(key) : errorMessage(e)
  },
  onSuccess: () =>
    router.replace({ name: 'student-subscribed', state: { saved: [...saved.value] } }),
  onSettled: () => queryClient.invalidateQueries({ queryKey: ['student'] }),
})
const busy = computed(() => confirm.isPending.value || confirm.isSuccess.value)
function submit() {
  if (busy.value || !complete.value) return
  error.value = null
  confirm.mutate()
}
</script>

<template>
  <TopBar
    :title="$t('choose.title')"
    :back="{ name: card ? 'student-subscribe' : 'student-courses' }"
  />
  <ErrorState
    v-if="failed"
    :error="failed.error.value"
    :retrying="failed.isFetching.value"
    @retry="failed.refetch()"
  />
  <SkeletonList v-else-if="loading" :count="5" />
  <EmptyState v-else-if="!card && !credits.length && !busy" :message="$t('choose.noCard')">
    <template #action>
      <AppButton size="sm" :to="{ name: 'student-subscribe' }">{{ $t('scan.start') }}</AppButton>
    </template>
  </EmptyState>
  <EmptyState v-else-if="!open.length && !busy" :message="$t('choose.none')" />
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
                card
                  ? $t('choose.valid', { courses: counted('materials', max) })
                  : $t('choose.waiting')
              }}
            </p>
            <p v-if="card" class="type-supporting text-secondary">
              <bdi dir="ltr">{{ card.checked.serial }}</bdi>
            </p>
          </div>
        </div>
        <h2 id="choose-label" class="type-notice-title text-primary">
          {{
            freeId !== null
              ? $t('choose.all')
              : $t('choose.pick', { courses: counted('materials', max) })
          }}
          <span class="type-supporting text-muted">
            {{ $t(freeId !== null ? 'choose.allBody' : 'choose.from') }}
          </span>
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
            :disabled="busy || (!chosen.includes(course.id) && chosen.length >= max)"
          />
          <span class="min-w-0 flex-1">
            <span class="block type-notice-title text-primary">{{ course.name }}</span>
            <span class="block type-supporting text-muted">
              <template v-if="isFree(course)">{{ $t('choose.freeNow') }}</template>
              <template v-else>
                {{ counted('tasks', course.templates.length) }} ·
                {{ waitingLabel(course.waiting_patients, 'course') }}
              </template>
            </span>
          </span>
        </label>
        <label
          v-for="course in card ? taken : []"
          :key="course.id"
          class="flex min-h-16.75 items-center gap-3 rounded-xl border border-soft bg-surface px-4 py-3 opacity-50"
        >
          <input type="checkbox" class="size-5 shrink-0" disabled />
          <span class="min-w-0 flex-1">
            <span class="block type-notice-title text-primary">{{ course.name }}</span>
            <span class="block type-supporting text-muted">
              {{ $t('choose.isOpen', { source: source(course.id) }) }}
            </span>
          </span>
        </label>
      </div>
    </div>
    <ActionBar>
      <NoteBox v-if="error" tone="err" live>{{ error }}</NoteBox>
      <p class="text-center type-supporting text-secondary" aria-live="polite">
        {{ $t('choose.chosen', { n: formatNumber(chosen.length), max: formatNumber(max) }) }} ·
        {{ $t(freeId !== null ? 'choose.withFree' : 'choose.final') }}
      </p>
      <AppButton block :disabled="!complete" :loading="busy" @click="submit">
        {{ $t(busy ? 'choose.submitting' : max === 1 ? 'choose.submitOne' : 'choose.submit') }}
      </AppButton>
    </ActionBar>
  </template>
</template>
