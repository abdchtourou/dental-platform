<script setup lang="ts">
/**
 * «فتح مادة ببطاقة» (launch frames 14, 15–19): the course is chosen before, in «موادي»; the student types
 * the code under the scratch layer and the card opens that course. Scanning with the camera is postponed.
 */
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { activateCard, fetchAvailableCourses } from '@/api/student'
import { isApiError } from '@/api/errors'
import { useSessionStore } from '@/stores/session'
import { useStudentStatus } from '@/composables/useStudentStatus'
import { useCountdown } from '@/composables/useCountdown'
import { cleanCode, isSerial } from '@/lib/cardCode'
import { errorMessage, formatWait } from '@/lib/errorMessage'
import { counted } from '@/lib/plural'
import { waitingLabel } from '@/lib/waiting'
import { t, te } from '@/i18n'
import ActionBar from '@/components/ui/ActionBar.vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppPill from '@/components/ui/AppPill.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import FormField from '@/components/ui/FormField.vue'
import ListRow from '@/components/ui/ListRow.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import SkeletonList from '@/components/ui/SkeletonList.vue'
import TextInput from '@/components/ui/TextInput.vue'
import TopBar from '@/components/ui/TopBar.vue'
import IconTooth from '@/assets/figma/tooth.svg?component'

const route = useRoute()
const router = useRouter()
const queryClient = useQueryClient()
const session = useSessionStore()
const { eligibility, verified, credits } = useStudentStatus()

const courses = useQuery({
  queryKey: ['student', 'courses'],
  queryFn: fetchAvailableCourses,
  enabled: verified,
})
const course = computed(() => courses.data.value?.find((c) => c.id === Number(route.query.course)))

const code = ref('')
const error = ref<string | null>(null)
const lockout = useCountdown()
watch(code, () => (error.value = null))

const activation = useMutation({
  mutationFn: activateCard,
  onSuccess: async (card) => {
    await router.replace({
      name: 'student-subscribed',
      state: { saved: card.credits.filter((c) => c.course_id).map((c) => c.subscription_id) },
    })
    await queryClient.invalidateQueries({ queryKey: ['student'] })
  },
  onError: (e) => {
    if (isApiError(e) && e.isRateLimited && e.retryAfter) lockout.start(e.retryAfter)
    const key = isApiError(e) ? `openCourse.errors.${e.code}` : ''
    error.value = te(key)
      ? t(key, { university: session.student?.university?.name ?? '' })
      : errorMessage(e)
    // The answer of an earlier try may have been lost: show the course as it is now.
    if (isApiError(e) && e.isConflict) {
      void queryClient.invalidateQueries({ queryKey: ['student', 'courses'] })
      void queryClient.invalidateQueries({ queryKey: ['student', 'subscriptions'] })
    }
  },
})
const busy = computed(() => activation.isPending.value || activation.isSuccess.value)

function submit() {
  if (busy.value || lockout.active.value || !course.value) return
  const typed = cleanCode(code.value)
  // The number printed beside the code is the usual mix-up; it would count as a failed try.
  error.value = !typed ? t('openCourse.required') : isSerial(typed) ? t('openCourse.serial') : null
  if (!error.value) activation.mutate({ code: typed, course_id: course.value.id })
}
</script>

<template>
  <TopBar :title="$t('openCourse.title')" :back="{ name: 'student-courses' }" />
  <EmptyState
    v-if="eligibility !== undefined && !verified"
    :message="$t('home.catalogue.afterVerification')"
  />
  <ErrorState
    v-else-if="courses.isError.value && !courses.data.value"
    :error="courses.error.value"
    :retrying="courses.isFetching.value"
    @retry="courses.refetch()"
  />
  <SkeletonList v-else-if="courses.data.value === undefined" :count="2" />
  <EmptyState
    v-else-if="!course || (course.already_picked && !busy)"
    :message="$t(course ? 'openCourse.alreadyOpen' : 'openCourse.pickFirst')"
  >
    <template #action>
      <AppButton size="sm" :to="{ name: 'student-courses' }">{{ $t('myCourses.title') }}</AppButton>
    </template>
  </EmptyState>
  <form v-else class="flex flex-1 flex-col gap-4" novalidate @submit.prevent="submit">
    <div class="flex w-full flex-col gap-4 md:max-w-[560px]">
      <ListRow
        :icon="IconTooth"
        :title="course.name"
        :meta="`${counted('tasks', course.templates.length)} · ${waitingLabel(course.waiting_patients, 'course')}`"
      >
        <template #end>
          <AppPill tone="neu">{{ $t('myCourses.locked') }}</AppPill>
        </template>
      </ListRow>
      <NoteBox v-if="credits.length">
        {{ $t('subscribe.waiting') }}
        <RouterLink :to="{ name: 'student-choose' }" class="focus-ring font-bold underline">
          {{ $t('subscribe.choose') }}
        </RouterLink>
      </NoteBox>
      <FormField v-slot="{ id, describedBy }" :label="$t('openCourse.code')">
        <TextInput
          :id="id"
          v-model="code"
          :ltr="code !== ''"
          :invalid="!!error"
          :aria-describedby="describedBy"
          :placeholder="$t('openCourse.placeholder')"
          maxlength="64"
          autocomplete="off"
          autocapitalize="characters"
          spellcheck="false"
        />
      </FormField>
      <NoteBox>
        <strong class="font-bold">{{ $t('openCourse.oneCourse') }}</strong>
        {{ $t('openCourse.where') }}
      </NoteBox>
      <NoteBox v-if="error" tone="err" live>
        {{ error }}
        <template v-if="lockout.active.value">({{ formatWait(lockout.remaining.value) }})</template>
      </NoteBox>
    </div>
    <ActionBar>
      <AppButton type="submit" block :loading="busy" :disabled="lockout.active.value">
        {{ $t(busy ? 'openCourse.opening' : 'openCourse.submit') }}
      </AppButton>
    </ActionBar>
  </form>
</template>
