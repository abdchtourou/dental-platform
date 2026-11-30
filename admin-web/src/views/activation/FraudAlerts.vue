<script setup lang="ts">
/**
 * Fraud alerts (Figma frame 55, the two cards above the log). Every role reads them; super admin and
 * auditor (`fraud.review`) mark one reviewed with an optional note. A 409 `alert_already_reviewed`
 * (someone else reviewed it first) is explained and the list refreshed. After a review the alert list
 * and the sidebar badges refresh. The status filter lives in ?alerts= (open by default).
 */
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { ShieldAlert, TriangleAlert } from 'lucide-vue-next'
import {
  listFraudAlerts,
  monitoringKeys,
  reviewFraudAlert,
  type AlertStatusFilter,
  type FraudAlert,
} from '@/api/monitoring'
import { isApiError } from '@/api/errors'
import { NAV_BADGES_KEY } from '@/composables/useNavBadges'
import { useSessionStore } from '@/stores/session'
import { useToastStore } from '@/stores/toast'
import { errorMessage } from '@/lib/errorMessage'
import { formatDateTime, formatNumber, formatRelative } from '@/lib/format'
import { shortDevice } from '@/lib/verification'
import FilterChips from '@/components/ui/FilterChips.vue'
import AppPill from '@/components/ui/AppPill.vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppModal from '@/components/ui/AppModal.vue'
import FormField from '@/components/ui/FormField.vue'
import TextInput from '@/components/ui/TextInput.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import LoadingState from '@/components/ui/LoadingState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'

const STATUSES: AlertStatusFilter[] = ['open', 'reviewed', 'all']
const NOTE_MAX = 255

const route = useRoute()
const router = useRouter()
const { t, te } = useI18n()
const session = useSessionStore()
const toast = useToastStore()
const queryClient = useQueryClient()
const canReview = computed(() => session.can('fraud.review'))

const status = computed<AlertStatusFilter>({
  get: () => {
    const s = route.query.alerts
    return typeof s === 'string' && (STATUSES as string[]).includes(s)
      ? (s as AlertStatusFilter)
      : 'open'
  },
  set: (value) =>
    void router.replace({
      query: {
        ...route.query,
        alerts: value === 'open' ? undefined : value,
        alerts_page: undefined,
      },
    }),
})
const page = computed<number>({
  get: () => Math.max(1, Number(route.query.alerts_page) || 1),
  set: (value) =>
    void router.replace({
      query: { ...route.query, alerts_page: value > 1 ? String(value) : undefined },
    }),
})

const query = useQuery({
  queryKey: computed(() => monitoringKeys.alerts(status.value, page.value)),
  queryFn: () => listFraudAlerts(status.value, page.value),
  placeholderData: keepPreviousData,
})
const alerts = computed(() => query.data.value?.data ?? [])
const meta = computed(() => query.data.value?.meta ?? null)

const chips = computed(() =>
  STATUSES.map((s) => ({
    value: s,
    label: t(`fraud.statuses.${s}`),
    count: s === 'open' ? (query.data.value?.open_count ?? null) : null,
  })),
)

function typeLabel(a: FraudAlert) {
  return te(`fraud.types.${a.type}`)
    ? t(`fraud.types.${a.type}`)
    : t('fraud.types.unknown', { type: a.type })
}
function isDeviceAlert(a: FraudAlert) {
  return a.type.startsWith('device') || a.type === 'repeated_failures'
}

// ---- review ------------------------------------------------------------------------------
const reviewing = ref<FraudAlert | null>(null)
const note = ref('')
const reviewOpen = computed({
  get: () => reviewing.value !== null,
  set: (open) => {
    if (!open && !review.isPending.value) reviewing.value = null
  },
})
const noteError = computed(() => (note.value.length > NOTE_MAX ? t('fraud.noteMax') : null))

function askReview(a: FraudAlert) {
  review.reset()
  note.value = ''
  reviewing.value = a
}

async function refresh() {
  await Promise.all([
    queryClient.invalidateQueries({ queryKey: monitoringKeys.alertsAll }),
    queryClient.invalidateQueries({ queryKey: NAV_BADGES_KEY }),
  ])
}

const review = useMutation({
  mutationFn: (a: FraudAlert) => reviewFraudAlert(a.id, note.value.trim() || null),
  onSuccess: async () => {
    reviewing.value = null
    toast.success(t('fraud.done'))
    await refresh()
  },
  onError: async (error) => {
    if (isApiError(error) && error.isConflict) {
      reviewing.value = null
      toast.warn(errorMessage(error))
      await refresh()
    }
  },
})
function submitReview() {
  if (reviewing.value && !noteError.value) review.mutate(reviewing.value)
}
</script>

<template>
  <section class="flex flex-col gap-3.5" aria-labelledby="fraud-title">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h2 id="fraud-title" class="type-section-title text-primary">{{ t('fraud.title') }}</h2>
      <FilterChips v-model="status" :options="chips" :label="t('fraud.filtersLabel')" />
    </div>

    <LoadingState v-if="query.isPending.value" />
    <ErrorState v-else-if="query.error.value" :error="query.error.value" @retry="query.refetch()" />
    <p
      v-else-if="alerts.length === 0"
      class="rounded-xl border border-soft bg-surface px-4 py-6 text-center type-body text-muted shadow-card"
    >
      {{ t(`fraud.empty.${status}`) }}
    </p>
    <ul v-else class="grid grid-cols-1 gap-5 lg:grid-cols-2" :aria-label="t('fraud.caption')">
      <li
        v-for="a in alerts"
        :key="a.id"
        class="flex flex-col gap-3 rounded-xl border border-soft bg-surface p-5 shadow-card"
        :data-testid="`fraud-alert-${a.id}`"
      >
        <div class="flex items-start gap-3">
          <span
            class="grid size-10 shrink-0 place-items-center rounded-md bg-error-surface text-error"
            aria-hidden="true"
          >
            <TriangleAlert v-if="isDeviceAlert(a)" :size="20" :stroke-width="1.8" />
            <ShieldAlert v-else :size="20" :stroke-width="1.8" />
          </span>
          <div class="flex min-w-0 flex-1 flex-col gap-1">
            <h3 class="type-section-title text-primary">{{ typeLabel(a) }}</h3>
            <p class="type-supporting text-muted">
              <time :datetime="a.created_at ?? undefined" :title="formatDateTime(a.created_at)">{{
                formatRelative(a.created_at)
              }}</time>
              ·
              {{
                te(`fraud.severity.${a.severity}`) ? t(`fraud.severity.${a.severity}`) : a.severity
              }}
            </p>
          </div>
        </div>
        <p class="type-body break-words text-secondary" data-testid="fraud-details">
          {{ a.details_ar }}
        </p>
        <dl
          v-if="a.student || a.device_id || a.serial"
          class="flex flex-wrap gap-x-4 gap-y-1 type-meta text-muted"
        >
          <div v-if="a.student" class="flex gap-1">
            <dt>{{ t('fraud.subject.student') }}:</dt>
            <dd>
              <RouterLink
                :to="{ name: 'students', params: { id: a.student.id } }"
                class="focus-ring rounded-xs text-brand-text underline"
                >{{ a.student.full_name }}</RouterLink
              >
            </dd>
          </div>
          <div v-if="a.device_id" class="flex gap-1">
            <dt>{{ t('fraud.subject.device') }}:</dt>
            <dd>
              <RouterLink
                :to="{ name: 'activation-log', query: { device: a.device_id } }"
                class="focus-ring rounded-xs type-mono text-brand-text underline"
                dir="ltr"
                :title="a.device_id"
                >{{ shortDevice(a.device_id) }}</RouterLink
              >
            </dd>
          </div>
          <div v-if="a.serial" class="flex gap-1">
            <dt>{{ t('fraud.subject.serial') }}:</dt>
            <dd>
              <RouterLink
                :to="{ name: 'card-lookup', query: { q: a.serial } }"
                class="focus-ring rounded-xs type-mono text-brand-text underline"
                dir="ltr"
                >{{ a.serial }}</RouterLink
              >
            </dd>
          </div>
        </dl>
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div class="flex flex-wrap items-center gap-2">
            <template v-if="a.status === 'open'">
              <AppPill v-if="a.auto_action" tone="err">{{
                te(`fraud.autoActions.${a.auto_action}`)
                  ? t(`fraud.autoActions.${a.auto_action}`)
                  : a.auto_action
              }}</AppPill>
              <AppPill v-else tone="warn">{{ t('fraud.awaiting') }}</AppPill>
            </template>
            <template v-else>
              <AppPill tone="succ">{{ t('fraud.reviewedPill') }}</AppPill>
              <span class="type-meta text-muted">{{
                t('fraud.reviewedBy', {
                  name: a.reviewed_by?.full_name ?? '—',
                  ago: formatRelative(a.reviewed_at),
                })
              }}</span>
            </template>
          </div>
          <AppButton
            v-if="a.status === 'open' && canReview"
            variant="secondary"
            @click="askReview(a)"
          >
            {{ t('fraud.review') }}
          </AppButton>
        </div>
      </li>
    </ul>

    <nav
      v-if="meta && meta.last_page > 1"
      :aria-label="t('table.pagination')"
      class="flex flex-wrap items-center justify-between gap-3 type-meta text-muted"
    >
      <span>{{
        t('table.pageOf', { page: formatNumber(meta.page), last: formatNumber(meta.last_page) })
      }}</span>
      <span class="flex gap-2">
        <AppButton
          variant="secondary"
          size="sm"
          :disabled="meta.page <= 1"
          @click="page = meta.page - 1"
          >{{ t('table.previous') }}</AppButton
        >
        <AppButton
          variant="secondary"
          size="sm"
          :disabled="meta.page >= meta.last_page"
          @click="page = meta.page + 1"
          >{{ t('table.next') }}</AppButton
        >
      </span>
    </nav>

    <AppModal
      v-model:open="reviewOpen"
      :title="t('fraud.reviewTitle')"
      :persistent="review.isPending.value"
    >
      <form
        v-if="reviewing"
        id="fraud-review-form"
        class="flex flex-col gap-4"
        novalidate
        @submit.prevent="submitReview"
      >
        <p class="type-section-title text-primary">{{ typeLabel(reviewing) }}</p>
        <p class="type-body text-secondary">{{ t('fraud.reviewBody') }}</p>
        <FormField
          v-slot="{ id, describedBy, invalid }"
          :label="t('fraud.note')"
          :error="noteError"
          optional
        >
          <TextInput
            :id="id"
            v-model="note"
            :invalid="invalid"
            :aria-describedby="describedBy"
            :placeholder="t('fraud.notePlaceholder')"
            :maxlength="NOTE_MAX"
          />
        </FormField>
        <NoteBox v-if="review.error.value" tone="err" live>{{
          errorMessage(review.error.value)
        }}</NoteBox>
      </form>
      <template #footer>
        <AppButton
          variant="secondary"
          :disabled="review.isPending.value"
          @click="reviewOpen = false"
        >
          {{ t('common.cancel') }}
        </AppButton>
        <AppButton
          type="submit"
          form="fraud-review-form"
          :loading="review.isPending.value"
          :disabled="!!noteError"
        >
          {{ t('fraud.confirm') }}
        </AppButton>
      </template>
    </AppModal>
  </section>
</template>
