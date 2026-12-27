<script setup lang="ts">
/**
 * Student profile (Figma frames 43, 44; PRD 04-SUP). Data rows (university and year, university number,
 * phone, device, failed attempts x/5, frozen-until, patient card visibility, bookings per status,
 * rejection reason), the subscriptions (course, source = card serial linking to the card lookup or
 * «يدوي · reason» with the ticket, expiry with expired / held / completed pills) and the support actions.
 *
 * Actions by permission: manual credit (every role; disabled when `you_can_grant` is false), change
 * university (every role), card visibility (super admin, auditor), «راجع وثيقته» for a pending student
 * (reviewers). The API never sends passwords, card codes or document paths.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { GraduationCap, Plus, UserCheck } from 'lucide-vue-next'
import {
  BOOKING_STATUSES,
  getStudent,
  setCardVisibility,
  studentKeys,
  type ChangeUniversityResult,
  type Subscription,
} from '@/api/students'
import { isApiError } from '@/api/errors'
import { useSessionStore } from '@/stores/session'
import { useToastStore } from '@/stores/toast'
import { errorMessage } from '@/lib/errorMessage'
import { formatDateTime, formatNumber, formatNumericDate } from '@/lib/format'
import { initial } from '@/lib/verification'
import { isValidSerial } from '@/lib/serial'
import AppPill, { type PillTone } from '@/components/ui/AppPill.vue'
import AppButton from '@/components/ui/AppButton.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import DataTable, { type Column } from '@/components/ui/DataTable.vue'
import LoadingState from '@/components/ui/LoadingState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import ManualCreditModal from './ManualCreditModal.vue'
import ChangeUniversityModal from './ChangeUniversityModal.vue'
import StudentTasks from './StudentTasks.vue'

const props = defineProps<{ id: number }>()
const { t, te } = useI18n()
const session = useSessionStore()
const toast = useToastStore()
const queryClient = useQueryClient()

const query = useQuery({
  queryKey: computed(() => studentKeys.detail(props.id)),
  queryFn: () => getStudent(props.id),
})
const s = computed(() => query.data.value)

const platformLabel = (p: 'android' | 'ios') => (p === 'ios' ? 'iOS' : 'Android')
const statusTone: Record<string, PillTone> = { verified: 'succ', pending: 'warn', rejected: 'err' }
function label(prefix: string, key: string | null | undefined) {
  if (!key) return '—'
  return te(`${prefix}.${key}`) ? t(`${prefix}.${key}`) : key
}

const bookings = computed(() => {
  const summary = s.value?.bookings_summary
  if (!summary || !summary.total) return t('students.profile.noBookings')
  return BOOKING_STATUSES.filter((k) => (summary[k] ?? 0) > 0)
    .map((k) => t(`students.profile.bookings.${k}`, { n: formatNumber(summary[k] ?? 0) }))
    .join(' · ')
})
const frozen = computed(() => {
  const until = s.value?.frozen_until
  return until && new Date(until).getTime() > Date.now() ? until : null
})

const columns = computed<Column[]>(() => [
  { key: 'course', label: t('students.profile.columns.course') },
  { key: 'source', label: t('students.profile.columns.source') },
  { key: 'expires', label: t('students.profile.columns.expires') },
])
function subPill(sub: Subscription): { tone: PillTone; key: string } | null {
  if (sub.completed_at) return { tone: 'succ', key: 'completed' }
  if (sub.held) return { tone: 'warn', key: 'held' }
  if (sub.expired) return { tone: 'neu', key: 'expired' }
  return null
}
const subKey = (sub: Subscription) => sub.id
/** Completion is the backend's rule (`completed_at`): every task of the course has reached its count. */
const hasCompleted = computed(() => (s.value?.subscriptions ?? []).some((sub) => sub.completed_at))

// ---- actions ------------------------------------------------------------------------------
const creditOpen = ref(false)
const moveOpen = ref(false)
const moved = ref<ChangeUniversityResult | null>(null)
watch(
  () => props.id,
  () => (moved.value = null),
)

const visibilityOpen = ref(false)
const visibility = useMutation({
  mutationFn: (reason: string) =>
    setCardVisibility(props.id, !s.value!.card_visibility, reason || null),
  onSuccess: async (result) => {
    visibilityOpen.value = false
    const name = s.value?.full_name ?? ''
    toast.success(
      result.card_visibility
        ? t('students.visibility.shown', { name })
        : t('students.visibility.hidden', { name }),
    )
    await queryClient.invalidateQueries({ queryKey: studentKeys.detail(props.id) })
  },
  onError: async (e) => {
    if (isApiError(e) && e.isConflict) {
      // card_visibility_unchanged: someone else changed it; explain and refresh.
      visibilityOpen.value = false
      toast.warn(errorMessage(e))
      await queryClient.invalidateQueries({ queryKey: studentKeys.detail(props.id) })
    }
  },
})
function askVisibility() {
  visibility.reset()
  visibilityOpen.value = true
}
const visibilityError = computed(() =>
  visibility.error.value &&
  !(isApiError(visibility.error.value) && visibility.error.value.isConflict)
    ? visibility.error.value
    : undefined,
)
</script>

<template>
  <LoadingState
    v-if="query.isPending.value"
    class="rounded-xl border border-soft bg-surface shadow-card"
  />
  <ErrorState
    v-else-if="query.error.value && !s"
    :error="query.error.value"
    @retry="query.refetch()"
  />
  <section
    v-else-if="s"
    class="flex flex-col gap-4 rounded-xl border border-soft bg-surface p-5 shadow-card"
    :aria-labelledby="`student-${s.id}`"
  >
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="flex items-center gap-3">
        <span
          class="grid size-9 shrink-0 place-items-center rounded-full bg-mist type-label-strong text-brand-text"
          aria-hidden="true"
          >{{ initial(s.full_name) }}</span
        >
        <h2 :id="`student-${s.id}`" class="type-section-title text-primary">{{ s.full_name }}</h2>
      </div>
      <AppPill :tone="statusTone[s.eligibility_status] ?? 'neu'">
        {{ label('students.statuses', s.eligibility_status) }}
      </AppPill>
    </div>

    <NoteBox v-if="moved" tone="ok" live>
      {{
        t('students.profile.movedNote', {
          university: moved.university.name,
          count: formatNumber(moved.held_count),
        })
      }}
    </NoteBox>

    <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2.5">
      <dt class="type-supporting text-muted">{{ t('students.profile.fields.university') }}</dt>
      <dd class="text-end type-label text-primary">
        {{
          t('students.profile.universityYear', {
            university: s.university?.name ?? '—',
            year: s.academic_year_label,
          })
        }}
      </dd>
      <dt class="type-supporting text-muted">{{ t('students.profile.fields.number') }}</dt>
      <dd class="text-end type-mono-field text-primary">
        <bdi dir="ltr">{{ s.university_number }}</bdi>
      </dd>
      <dt class="type-supporting text-muted">{{ t('students.profile.fields.phone') }}</dt>
      <dd class="text-end type-mono-field text-primary">
        <bdi dir="ltr">{{ s.phone }}</bdi>
      </dd>
      <template v-if="s.heard_from">
        <dt class="type-supporting text-muted">{{ t('students.profile.fields.heardFrom') }}</dt>
        <dd class="text-end type-label text-primary">
          {{ label('students.heardFrom', s.heard_from) }}
        </dd>
      </template>
      <dt class="type-supporting text-muted">{{ t('students.profile.fields.device') }}</dt>
      <dd class="text-end text-primary">
        <bdi v-if="s.device_id" dir="ltr" class="type-mono-field">{{
          s.device_platform ? `${platformLabel(s.device_platform)} · ${s.device_id}` : s.device_id
        }}</bdi>
        <span v-else class="type-label text-muted">{{ t('students.profile.noDevice') }}</span>
      </dd>
      <dt class="type-supporting text-muted">{{ t('students.profile.fields.attempts') }}</dt>
      <dd
        :class="[
          'text-end type-label',
          s.failed_attempts.count >= (s.failed_attempts.max ?? Infinity)
            ? 'text-error'
            : 'text-primary',
        ]"
      >
        {{
          t('students.profile.attempts', {
            count: formatNumber(s.failed_attempts.count),
            max: formatNumber(s.failed_attempts.max),
          })
        }}
      </dd>
      <template v-if="frozen">
        <dt class="type-supporting text-muted">{{ t('students.profile.fields.frozen') }}</dt>
        <dd class="text-end type-label text-error">{{ formatDateTime(frozen) }}</dd>
      </template>
      <dt class="type-supporting text-muted">{{ t('students.profile.fields.card') }}</dt>
      <dd class="flex flex-wrap items-center justify-end gap-2 type-label text-primary">
        <span data-testid="card-published" :class="s.published ? 'text-success' : 'text-muted'">{{
          t(s.published ? 'students.profile.published' : 'students.profile.notPublished', {
            count: formatNumber(s.tasks_count),
          })
        }}</span>
        <span class="text-muted" aria-hidden="true">·</span>
        <span data-testid="card-visibility">{{
          s.card_visibility ? t('students.profile.cardVisible') : t('students.profile.cardHidden')
        }}</span>
        <AppButton
          v-if="session.can('students.card_visibility')"
          variant="secondary"
          size="sm"
          @click="askVisibility"
        >
          {{ s.card_visibility ? t('students.profile.hideCard') : t('students.profile.showCard') }}
        </AppButton>
      </dd>
      <dt class="type-supporting text-muted">{{ t('students.profile.fields.bookings') }}</dt>
      <dd class="text-end type-label text-primary">{{ bookings }}</dd>
      <template v-if="s.rejection_reason">
        <dt class="type-supporting text-muted">{{ t('students.profile.fields.rejection') }}</dt>
        <dd class="text-end type-label text-error">
          {{ label('verifications.reason.options', s.rejection_reason) }}
        </dd>
      </template>
    </dl>

    <h3 class="type-section-title text-primary">{{ t('students.profile.subscriptionsTitle') }}</h3>
    <p v-if="s.subscriptions.length === 0" class="type-supporting text-muted">
      {{ t('students.profile.noSubscriptions') }}
    </p>
    <DataTable
      v-else
      :columns="columns"
      :rows="s.subscriptions"
      :row-key="subKey"
      :caption="t('students.profile.subscriptionsCaption')"
      :min-width="460"
    >
      <template #cell-course="{ row }">
        <span v-if="row.course" class="text-primary">{{ row.course.name }}</span>
        <span v-else class="text-muted">{{ t('students.profile.coursePending') }}</span>
      </template>
      <template #cell-source="{ row }">
        <template v-if="row.source === 'card' && row.card_serial">
          <RouterLink
            v-if="isValidSerial(row.card_serial)"
            :to="{ name: 'card-lookup', query: { q: row.card_serial } }"
            class="focus-ring type-mono text-brand-text underline"
            dir="ltr"
            >{{ row.card_serial }}</RouterLink
          >
          <span v-else class="type-mono" dir="ltr">{{ row.card_serial }}</span>
        </template>
        <span v-else-if="row.source === 'free'" class="type-body text-secondary">{{
          t('students.profile.free')
        }}</span>
        <span v-else class="flex flex-col gap-0.5">
          <span class="type-body text-secondary">{{
            t('students.profile.manual', { reason: label('students.reasons', row.manual_reason) })
          }}</span>
          <bdi v-if="row.ticket_ref" dir="ltr" class="type-mono text-muted">{{
            row.ticket_ref
          }}</bdi>
        </span>
      </template>
      <template #cell-expires="{ row }">
        <span class="flex flex-wrap items-center gap-2">
          <span class="whitespace-nowrap">{{ formatNumericDate(row.expires_at) }}</span>
          <AppPill
            v-if="subPill(row)"
            :tone="subPill(row)!.tone"
            :title="
              subPill(row)!.key === 'completed' ? t('students.profile.completedHint') : undefined
            "
          >
            {{ t(`students.profile.subStatus.${subPill(row)!.key}`) }}
          </AppPill>
        </span>
      </template>
    </DataTable>
    <p v-if="hasCompleted" class="-mt-2 type-meta text-muted" data-testid="completed-hint">
      {{ t('students.profile.subStatus.completed') }}: {{ t('students.profile.completedHint') }}
    </p>

    <StudentTasks :student-id="s.id" :tasks="s.tasks" />

    <div class="flex flex-wrap gap-2.5">
      <AppButton
        v-if="s.eligibility_status === 'pending' && session.can('verifications.review')"
        :to="
          s.pending_verification_id
            ? { name: 'verifications', params: { id: s.pending_verification_id } }
            : { name: 'verifications' }
        "
      >
        <template #icon><UserCheck :size="18" :stroke-width="1.8" aria-hidden="true" /></template>
        {{ t('students.profile.reviewDocument') }}
      </AppButton>
      <AppButton
        v-if="session.can('students.manual_credit')"
        variant="secondary"
        :disabled="!s.manual_credits.you_can_grant"
        aria-describedby="manual-credit-note"
        @click="creditOpen = true"
      >
        <template #icon><Plus :size="18" :stroke-width="1.8" aria-hidden="true" /></template>
        {{ t('students.profile.grant') }}
      </AppButton>
      <AppButton
        v-if="session.can('students.change_university')"
        variant="secondary"
        @click="moveOpen = true"
      >
        <template #icon
          ><GraduationCap :size="18" :stroke-width="1.8" aria-hidden="true"
        /></template>
        {{ t('students.profile.changeUniversity') }}
      </AppButton>
    </div>
    <p
      v-if="!s.manual_credits.you_can_grant && s.manual_credits.your_cap !== null"
      class="type-meta text-warning"
      data-testid="cap-reached"
    >
      {{
        t('students.profile.capReached', {
          count: formatNumber(s.manual_credits.count),
          cap: formatNumber(s.manual_credits.your_cap),
        })
      }}
    </p>
    <p id="manual-credit-note" class="type-meta text-muted">
      {{ t('students.profile.manualNote') }}
    </p>

    <ManualCreditModal
      v-if="session.can('students.manual_credit')"
      v-model:open="creditOpen"
      :student="s"
    />
    <ChangeUniversityModal
      v-if="session.can('students.change_university')"
      v-model:open="moveOpen"
      :student="s"
      @moved="moved = $event"
    />
    <ConfirmDialog
      v-if="session.can('students.card_visibility')"
      v-model:open="visibilityOpen"
      :title="
        s.card_visibility
          ? t('students.visibility.hideTitle', { name: s.full_name })
          : t('students.visibility.showTitle', { name: s.full_name })
      "
      :confirm-label="
        s.card_visibility ? t('students.visibility.hide') : t('students.visibility.show')
      "
      :tone="s.card_visibility ? 'danger' : 'primary'"
      :reason-label="t('students.visibility.reason')"
      reason-optional
      :busy="visibility.isPending.value"
      :error="visibilityError"
      @confirm="visibility.mutate($event)"
    >
      {{
        s.card_visibility ? t('students.visibility.hideBody') : t('students.visibility.showBody')
      }}
    </ConfirmDialog>
  </section>
</template>
