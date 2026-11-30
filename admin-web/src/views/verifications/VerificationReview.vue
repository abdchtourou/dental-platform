<script setup lang="ts">
/**
 * Review panel of one request (Figma frames 41, 42). Mounted only when the reviewer opens a request
 * (keyed by id), so the audited detail is requested once per opening: no prefetch, polling or refetch on
 * focus (detailQueryOptions). «طلب رابط جديد» re-requests it on purpose when the 5-minute link expires.
 *
 * Decision: approve, or reject with a reason from the fixed list; both ask for confirmation. Then the
 * panel moves to `next_id`, or the page shows the empty queue. A 409 (another reviewer decided first)
 * says so and moves to the next pending request.
 */
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { Check, Info, X } from 'lucide-vue-next'
import {
  REJECTION_REASONS,
  decideVerification,
  detailQueryOptions,
  getVerification,
  verificationKeys,
  type DecisionInput,
  type RejectionReason,
  type VerificationStatus,
} from '@/api/verifications'
import { isApiError } from '@/api/errors'
import { NAV_BADGES_KEY } from '@/composables/useNavBadges'
import { useToastStore } from '@/stores/toast'
import { formatDateTime } from '@/lib/format'
import { nextPendingAfterConflict } from '@/lib/verification'
import AppPill, { type PillTone } from '@/components/ui/AppPill.vue'
import AppButton from '@/components/ui/AppButton.vue'
import FormField from '@/components/ui/FormField.vue'
import SelectInput from '@/components/ui/SelectInput.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import LoadingState from '@/components/ui/LoadingState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import DocumentViewer from '@/components/domain/DocumentViewer.vue'

const props = defineProps<{ id: number; refreshQueue: () => Promise<number[]> }>()
const emit = defineEmits<{ go: [id: number | null] }>()
const { t, te } = useI18n()
const queryClient = useQueryClient()
const toast = useToastStore()

const detail = useQuery({
  queryKey: computed(() => verificationKeys.detail(props.id)),
  queryFn: () => getVerification(props.id),
  ...detailQueryOptions,
})
const v = computed(() => detail.data.value)
const isPending = computed(() => v.value?.status === 'pending')

const statusTone: Record<VerificationStatus, PillTone> = {
  pending: 'warn',
  approved: 'succ',
  rejected: 'err',
}

function label(prefix: string, key: string | null | undefined): string {
  if (!key) return '—'
  return te(`${prefix}.${key}`) ? t(`${prefix}.${key}`) : key
}

const reasonOptions = computed(() =>
  REJECTION_REASONS.map((r) => ({ value: r, label: t(`verifications.reason.options.${r}`) })),
)
const reason = ref<RejectionReason | undefined>(undefined)
const reasonError = ref<string | null>(null)

const confirming = ref<'approved' | 'rejected' | null>(null)
const confirmOpen = computed({
  get: () => confirming.value !== null,
  set: (open) => {
    if (!open && !decide.isPending.value) confirming.value = null
  },
})

function askApprove() {
  reasonError.value = null
  decide.reset()
  confirming.value = 'approved'
}
function askReject() {
  decide.reset()
  if (!reason.value) {
    reasonError.value = t('verifications.reason.required')
    return
  }
  reasonError.value = null
  confirming.value = 'rejected'
}

const decide = useMutation({
  mutationFn: (input: DecisionInput) => decideVerification(props.id, input),
  onSuccess: async (result) => {
    const name = v.value?.student.full_name ?? ''
    toast.success(
      result.decision === 'approved'
        ? t('verifications.approved', { name })
        : t('verifications.rejected', { name }),
    )
    confirming.value = null
    await afterDecision()
    emit('go', result.next_id)
  },
  onError: async (error) => {
    if (isApiError(error) && error.isConflict) {
      confirming.value = null
      toast.warn(t('verifications.conflict'))
      await afterDecision()
      emit('go', nextPendingAfterConflict(await props.refreshQueue(), props.id))
    }
    // Other errors stay in the confirmation dialog (ConfirmDialog shows the Arabic message).
  },
})

async function afterDecision() {
  queryClient.removeQueries({ queryKey: verificationKeys.detail(props.id) })
  await Promise.all([
    queryClient.invalidateQueries({ queryKey: ['verifications', 'queue'] }),
    queryClient.invalidateQueries({ queryKey: NAV_BADGES_KEY }),
    queryClient.invalidateQueries({ queryKey: ['students'] }),
  ])
}

function confirm() {
  if (confirming.value === 'approved') decide.mutate({ decision: 'approved' })
  else if (confirming.value === 'rejected' && reason.value)
    decide.mutate({ decision: 'rejected', reason: reason.value })
}

const confirmError = computed(() =>
  decide.error.value && !(isApiError(decide.error.value) && decide.error.value.isConflict)
    ? decide.error.value
    : undefined,
)
</script>

<template>
  <LoadingState
    v-if="detail.isPending.value"
    class="rounded-xl border border-soft bg-surface shadow-card"
  />
  <ErrorState
    v-else-if="detail.error.value"
    :error="detail.error.value"
    @retry="detail.refetch()"
  />
  <section
    v-else-if="v"
    class="flex flex-col gap-4 rounded-xl border border-soft bg-surface p-5 shadow-card"
    :aria-labelledby="`verification-${v.id}-title`"
  >
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h2 :id="`verification-${v.id}-title`" class="type-section-title text-primary">
        {{ v.student.full_name }}
      </h2>
      <AppPill :tone="statusTone[v.status]">{{ t(`verifications.status.${v.status}`) }}</AppPill>
    </div>

    <DocumentViewer
      :url="v.document.url"
      :expires-at="v.document.expires_at"
      :kind="v.document.kind"
      :name="v.student.full_name"
      :refreshing="detail.isFetching.value"
      @refresh="detail.refetch()"
    />

    <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2.5">
      <dt class="type-supporting text-muted">{{ t('verifications.fields.university') }}</dt>
      <dd class="text-end type-label text-primary">{{ v.university.name }}</dd>
      <dt class="type-supporting text-muted">{{ t('verifications.fields.year') }}</dt>
      <dd class="text-end type-label text-primary">
        {{ v.student.academic_year_label }}
      </dd>
      <dt class="type-supporting text-muted">{{ t('verifications.fields.number') }}</dt>
      <dd class="text-end type-label text-primary">
        <span dir="ltr">{{ v.student.university_number }}</span>
      </dd>
      <dt class="type-supporting text-muted">{{ t('verifications.fields.documentType') }}</dt>
      <dd class="text-end type-label text-primary">
        {{ label('verifications.documentTypes', v.document.type) }}
      </dd>
      <dt class="type-supporting text-muted">{{ t('verifications.fields.submittedAt') }}</dt>
      <dd class="text-end type-label text-primary">{{ formatDateTime(v.submitted_at) }}</dd>
      <template v-if="!isPending">
        <dt class="type-supporting text-muted">{{ t('verifications.fields.decidedBy') }}</dt>
        <dd class="text-end type-label text-primary">{{ v.decided_by?.full_name ?? '—' }}</dd>
        <dt class="type-supporting text-muted">{{ t('verifications.fields.decidedAt') }}</dt>
        <dd class="text-end type-label text-primary">{{ formatDateTime(v.decided_at) }}</dd>
        <template v-if="v.reason">
          <dt class="type-supporting text-muted">{{ t('verifications.fields.reason') }}</dt>
          <dd class="text-end type-label text-primary">
            {{ label('verifications.reason.options', v.reason) }}
          </dd>
        </template>
      </template>
    </dl>

    <NoteBox tone="info">
      <span class="flex items-start gap-2.5">
        <Info :size="20" :stroke-width="1.8" class="mt-px shrink-0" aria-hidden="true" />
        {{ t('verifications.hint') }}
      </span>
    </NoteBox>

    <template v-if="isPending">
      <FormField
        v-slot="{ id: fieldId, describedBy, invalid }"
        :label="t('verifications.reason.label')"
        :error="reasonError"
      >
        <SelectInput
          :id="fieldId"
          v-model="reason"
          :options="reasonOptions"
          :placeholder="t('verifications.reason.placeholder')"
          :invalid="invalid"
          :aria-describedby="describedBy"
          @update:model-value="reasonError = null"
        />
      </FormField>

      <div class="flex gap-3">
        <AppButton variant="success-soft" class="flex-1" @click="askApprove">
          <template #icon><Check :size="18" :stroke-width="1.8" aria-hidden="true" /></template>
          {{ t('verifications.approve') }}
        </AppButton>
        <AppButton variant="danger-soft" @click="askReject">
          <template #icon><X :size="18" :stroke-width="1.8" aria-hidden="true" /></template>
          {{ t('verifications.reject') }}
        </AppButton>
      </div>
    </template>
    <template v-else>
      <p class="type-meta text-muted">{{ t('verifications.decidedNote') }}</p>
      <div class="flex gap-2">
        <AppButton v-if="v.next_id" size="sm" @click="emit('go', v.next_id)">
          {{ t('verifications.next') }}
        </AppButton>
        <AppButton variant="secondary" size="sm" @click="emit('go', null)">
          {{ t('verifications.backToQueue') }}
        </AppButton>
      </div>
    </template>

    <ConfirmDialog
      v-model:open="confirmOpen"
      :title="
        confirming === 'rejected'
          ? t('verifications.confirmReject.title', { name: v.student.full_name })
          : t('verifications.confirmApprove.title', { name: v.student.full_name })
      "
      :confirm-label="
        confirming === 'rejected'
          ? t('verifications.confirmReject.confirm')
          : t('verifications.confirmApprove.confirm')
      "
      :tone="confirming === 'rejected' ? 'danger' : 'primary'"
      :busy="decide.isPending.value"
      :error="confirmError"
      @confirm="confirm"
    >
      <template v-if="confirming === 'rejected' && reason">
        {{
          t('verifications.confirmReject.body', {
            reason: t(`verifications.reason.options.${reason}`),
          })
        }}
      </template>
      <template v-else>{{ t('verifications.confirmApprove.body') }}</template>
    </ConfirmDialog>
  </section>
</template>
