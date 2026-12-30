<script setup lang="ts">
/**
 * «مسح البطاقة» (frames QR 07, 08, 14–20): the card is scanned, or its code typed, and checked. The check
 * leaves it unused; its courses are picked next. `?course=` selects one of them in advance.
 */
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useMutation, useQuery } from '@tanstack/vue-query'
import { checkCard, fetchAvailableCourses } from '@/api/student'
import { isApiError } from '@/api/errors'
import { useSessionStore } from '@/stores/session'
import { useStudentStatus } from '@/composables/useStudentStatus'
import { useFreeCourse } from '@/composables/useFreeCourse'
import { useCountdown } from '@/composables/useCountdown'
import { useScannedCard } from '@/composables/useScannedCard'
import { parseCardQr } from '@/lib/cardCode'
import { errorMessage, formatWait } from '@/lib/errorMessage'
import { counted } from '@/lib/plural'
import { t, te } from '@/i18n'
import ActionBar from '@/components/ui/ActionBar.vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppSheet from '@/components/ui/AppSheet.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import SkeletonList from '@/components/ui/SkeletonList.vue'
import TopBar from '@/components/ui/TopBar.vue'
import CardScanner from './CardScanner.vue'
import ManualCodeForm from './ManualCodeForm.vue'
import IconError from '@/assets/figma/note-error.svg?component'
import IconQr from '@/assets/figma/qr.svg?component'

const route = useRoute()
const router = useRouter()
const session = useSessionStore()
const scanned = useScannedCard()
const { eligibility, verified, credits } = useStudentStatus()
const { query: free, canChoose } = useFreeCourse()
const courses = useQuery({
  queryKey: ['student', 'courses'],
  queryFn: fetchAvailableCourses,
  enabled: verified,
})
const allOpen = computed(
  () => !!courses.data.value?.length && courses.data.value.every((c) => c.already_picked),
)
const loading = computed(
  () =>
    eligibility.value === undefined ||
    !free.isFetched.value ||
    (verified.value && courses.data.value === undefined),
)

const scanner = ref<InstanceType<typeof CardScanner> | null>(null)
const manual = ref<InstanceType<typeof ManualCodeForm> | null>(null)
const camera = ref<'off' | 'starting' | 'on'>('off')
const cameraError = ref(false)
const error = ref<string | null>(null)
/** Said where the student looks: under the code box, or under the camera. */
const byHand = ref(false)
const lockout = useCountdown()

const refused = ref(false)
const refusal = ref('')

const check = useMutation({
  mutationFn: checkCard,
  onSuccess: async (checked, card) => {
    scanned.value = { card, checked, course: Number(route.query.course) || null }
    await router.push({ name: 'student-choose' })
  },
  onError: (e, card) => {
    if (isApiError(e) && e.code === 'TOO_MANY_COURSES') {
      const { course_count, available } = e.details as { course_count: number; available: number }
      refusal.value = t('scan.refused.body', {
        card: counted('materials', course_count),
        left: counted('materials', available),
      })
      refused.value = true
      return
    }
    if (isApiError(e) && e.isRateLimited && e.retryAfter) lockout.start(e.retryAfter)
    const code = isApiError(e) ? e.code : ''
    const key = `scan.errors.${code === 'CODE_INVALID' && card.method === 'manual' ? 'typed' : code}`
    error.value = te(key)
      ? t(key, { university: session.student?.university?.name ?? '' })
      : errorMessage(e)
  },
})
const message = computed(() => {
  if (!error.value || !lockout.active.value) return error.value
  return `${error.value} (${formatWait(lockout.remaining.value)})`
})
const busy = computed(() => check.isPending.value || check.isSuccess.value)

function clear() {
  error.value = null
  cameraError.value = false
}
function scan() {
  clear()
  byHand.value = false
  void scanner.value?.start()
}
function scanAgain() {
  refused.value = false
  scan()
}
function read(text: string) {
  const card = parseCardQr(text)
  if (card) check.mutate({ ...card, method: 'qr' })
  else error.value = t('scan.errors.CODE_INVALID')
}
function cameraFailed(message: string) {
  error.value = message
  cameraError.value = true
  manual.value?.show()
}
function typed(code: string) {
  if (busy.value || lockout.active.value) return
  clear()
  byHand.value = true
  scanner.value?.stop()
  check.mutate({ code, method: 'manual' })
}
</script>

<template>
  <TopBar :title="$t('scan.title')" :back="{ name: 'student-courses' }" />
  <ErrorState
    v-if="courses.isError.value && !courses.data.value"
    :error="courses.error.value"
    :retrying="courses.isFetching.value"
    @retry="courses.refetch()"
  />
  <SkeletonList v-else-if="loading" :count="2" />
  <EmptyState v-else-if="!verified" :message="$t('home.catalogue.afterVerification')" />
  <EmptyState v-else-if="canChoose" :message="$t('scan.freeFirst')">
    <template #action>
      <AppButton size="sm" :to="{ name: 'student-free' }">{{ $t('free.choose') }}</AppButton>
    </template>
  </EmptyState>
  <EmptyState v-else-if="allOpen" :message="$t('myCourses.allOpen')">
    <template #action>
      <AppButton size="sm" :to="{ name: 'student-courses' }">{{ $t('myCourses.title') }}</AppButton>
    </template>
  </EmptyState>
  <template v-else>
    <div class="grid items-start gap-4 md:grid-cols-2 md:gap-6">
      <CardScanner
        ref="scanner"
        v-model:state="camera"
        :blocked="cameraError"
        @scan="read"
        @error="cameraFailed"
      />
      <div class="flex min-w-0 flex-col gap-4">
        <NoteBox v-if="credits.length">
          {{ $t('subscribe.waiting') }}
          <RouterLink :to="{ name: 'student-choose' }" class="focus-ring font-bold underline">
            {{ $t('subscribe.choose') }}
          </RouterLink>
        </NoteBox>
        <NoteBox>
          <i18n-t keypath="scan.info" scope="global" tag="span">
            <template #count>
              <strong class="font-bold">{{ $t('scan.infoCount') }}</strong>
            </template>
          </i18n-t>
        </NoteBox>
        <NoteBox v-if="message && !byHand" tone="err" live>{{ message }}</NoteBox>
        <ManualCodeForm
          ref="manual"
          :busy="busy"
          :disabled="lockout.active.value"
          :refusal="byHand ? message : null"
          @submit="typed"
          @edit="error = null"
        />
      </div>
    </div>
    <ActionBar>
      <AppButton v-if="camera === 'on'" block variant="secondary" @click="scanner?.stop()">
        {{ $t('scan.stop') }}
      </AppButton>
      <AppButton
        v-else
        block
        :disabled="lockout.active.value"
        :loading="busy || camera === 'starting'"
        @click="scan"
      >
        <template #icon><FigmaIcon :icon="IconQr" /></template>
        {{
          $t(
            busy
              ? 'scan.checking'
              : camera === 'starting'
                ? 'scan.starting'
                : cameraError
                  ? 'scan.retry'
                  : 'scan.start',
          )
        }}
      </AppButton>
    </ActionBar>
    <AppSheet
      v-model:open="refused"
      tone="err"
      :title="$t('scan.refused.title')"
      :description="refusal"
    >
      <template #icon><FigmaIcon :icon="IconError" /></template>
      <AppButton block @click="scanAgain">{{ $t('scan.refused.again') }}</AppButton>
      <AppButton block variant="secondary" :to="{ name: 'student-courses' }">
        {{ $t('scan.refused.back') }}
      </AppButton>
    </AppSheet>
  </template>
</template>
