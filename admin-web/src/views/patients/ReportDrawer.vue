<script setup lang="ts">
/**
 * Report drawer (Figma frames 59 open, 60 closed). The patient, the student (link to the profile), a
 * read-only booking summary, the note and the action history with admin names. Actions (every role):
 * WARN keeps the report open, HIDE_CARD hides the student's card and closes it, CLOSE closes it; each
 * one is confirmed. A 409 `report_closed` is explained and the drawer refreshes; a closed report shows no
 * action. The booking is never changed (no such call exists). Nothing is said about notifications.
 */
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { Info } from 'lucide-vue-next'
import {
  actOnReport,
  getReport,
  patientKeys,
  type ReportAction,
  type ReportDetail,
} from '@/api/patients'
import { studentKeys } from '@/api/students'
import { isApiError } from '@/api/errors'
import { NAV_BADGES_KEY } from '@/composables/useNavBadges'
import { dashboardKeys } from '@/api/admins'
import { useSessionStore } from '@/stores/session'
import { useToastStore } from '@/stores/toast'
import { errorMessage } from '@/lib/errorMessage'
import { formatDateTime, formatRelative } from '@/lib/format'
import AppDrawer from '@/components/ui/AppDrawer.vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppPill from '@/components/ui/AppPill.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import LoadingState from '@/components/ui/LoadingState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'

const props = defineProps<{ id: number }>()
const open = defineModel<boolean>('open', { required: true })
const { t, te } = useI18n()
const session = useSessionStore()
const toast = useToastStore()
const queryClient = useQueryClient()
const canAct = computed(() => session.can('reports.handle'))

const query = useQuery({
  queryKey: computed(() => patientKeys.report(props.id)),
  queryFn: () => getReport(props.id),
})
const r = computed(() => query.data.value)

function typeLabel(type: string) {
  return te(`reports.types.${type}`)
    ? t(`reports.types.${type}`)
    : t('reports.types.unknown', { type })
}
function bookingLabel(status: string) {
  return te(`bookingStatus.${status}`) ? t(`bookingStatus.${status}`) : status
}
function historyLabel(action: string) {
  return te(`reports.history.${action}`) ? t(`reports.history.${action}`) : action
}

const pending = ref<ReportAction | null>(null)
const confirmOpen = computed({
  get: () => pending.value !== null,
  set: (v) => {
    if (!v && !act.isPending.value) pending.value = null
  },
})

async function refreshAll() {
  await Promise.all([
    queryClient.invalidateQueries({ queryKey: patientKeys.reportsAll }),
    queryClient.invalidateQueries({ queryKey: patientKeys.stats }),
    queryClient.invalidateQueries({ queryKey: NAV_BADGES_KEY }),
    queryClient.invalidateQueries({ queryKey: dashboardKeys.all }),
    queryClient.invalidateQueries({ queryKey: studentKeys.all }),
  ])
}

const act = useMutation({
  mutationFn: (action: ReportAction) => actOnReport(props.id, action),
  onSuccess: (detail: ReportDetail, action) => {
    pending.value = null
    queryClient.setQueryData(patientKeys.report(props.id), detail)
    toast.success(t(`reports.done.${action}`))
    void refreshAll()
  },
  onError: (e) => {
    if (isApiError(e) && e.isConflict) {
      // report_closed: someone else closed it. Explain, refresh, hide the actions.
      pending.value = null
      toast.warn(errorMessage(e))
      void refreshAll()
    }
  },
})
const confirmError = computed(() =>
  act.error.value && !(isApiError(act.error.value) && act.error.value.isConflict)
    ? act.error.value
    : undefined,
)
function ask(action: ReportAction) {
  act.reset()
  pending.value = action
}
</script>

<template>
  <AppDrawer
    v-model:open="open"
    :title="r ? t('reports.drawer.title', { type: typeLabel(r.type) }) : t('reports.title')"
  >
    <LoadingState v-if="query.isPending.value" bare />
    <ErrorState
      v-else-if="query.error.value && !r"
      :error="query.error.value"
      @retry="query.refetch()"
    />
    <div v-else-if="r" class="flex flex-col gap-4">
      <div class="flex items-center justify-between gap-3">
        <AppPill :tone="r.status === 'open' ? 'err' : 'neu'" data-testid="report-status">
          {{ t(`reports.status.${r.status}`) }}
        </AppPill>
        <time
          :datetime="r.created_at ?? undefined"
          :title="formatDateTime(r.created_at)"
          class="type-supporting text-muted"
        >
          {{ formatRelative(r.created_at) }}
        </time>
      </div>

      <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2.5">
        <dt class="type-supporting text-muted">{{ t('reports.drawer.patient') }}</dt>
        <dd class="text-end type-label text-primary">{{ r.patient.full_name }}</dd>
        <dt class="type-supporting text-muted">{{ t('reports.drawer.phone') }}</dt>
        <dd class="text-end type-mono text-primary">
          <bdi dir="ltr">{{ r.patient.phone }}</bdi>
        </dd>
        <dt class="type-supporting text-muted">{{ t('reports.drawer.city') }}</dt>
        <dd class="text-end type-label text-primary">{{ r.patient.city }}</dd>
        <dt class="type-supporting text-muted">{{ t('reports.drawer.student') }}</dt>
        <dd class="text-end">
          <RouterLink
            :to="{ name: 'students', params: { id: r.student.id } }"
            class="focus-ring type-label text-brand-text underline"
          >
            {{ r.student.full_name }}
          </RouterLink>
        </dd>
        <dt class="type-supporting text-muted">{{ t('reports.drawer.university') }}</dt>
        <dd class="text-end type-label text-primary">{{ r.student.university?.name ?? '—' }}</dd>
        <dt class="type-supporting text-muted">{{ t('reports.drawer.card') }}</dt>
        <dd class="text-end type-label text-primary" data-testid="report-card">
          {{
            r.student.card_visibility
              ? t('reports.drawer.cardVisible')
              : t('reports.drawer.cardHidden')
          }}
        </dd>
        <dt class="type-supporting text-muted">{{ t('reports.drawer.booking') }}</dt>
        <dd class="text-end type-label text-primary" data-testid="report-booking">
          {{
            t('reports.drawer.bookingSummary', {
              status: bookingLabel(r.booking.status),
              created: formatDateTime(r.booking.created_at),
            })
          }}
        </dd>
        <dt class="type-supporting text-muted">{{ t('reports.drawer.note') }}</dt>
        <dd class="text-end type-body break-words whitespace-pre-line text-primary">
          {{ r.note }}
        </dd>
      </dl>
      <p class="type-meta text-muted">{{ t('reports.drawer.bookingReadOnly') }}</p>

      <section class="flex flex-col gap-2" :aria-label="t('reports.drawer.history')">
        <h3 class="type-label-strong text-primary">{{ t('reports.drawer.history') }}</h3>
        <p v-if="r.actions.length === 0" class="type-supporting text-muted">
          {{ t('reports.drawer.noHistory') }}
        </p>
        <ol v-else class="flex flex-col gap-1.5" data-testid="report-history">
          <li v-for="(a, i) in r.actions" :key="i" class="type-supporting text-secondary">
            {{
              t('reports.drawer.historyLine', {
                action: historyLabel(a.action),
                admin: a.admin_name ?? '—',
                at: formatDateTime(a.at),
              })
            }}
          </li>
        </ol>
      </section>

      <NoteBox v-if="r.status === 'open'" tone="info">
        <span class="flex items-start gap-2.5">
          <Info :size="20" :stroke-width="1.8" class="mt-px shrink-0" aria-hidden="true" />
          {{ t('reports.drawer.explain') }}
        </span>
      </NoteBox>
      <NoteBox v-else tone="info">{{ t('reports.drawer.closedNote') }}</NoteBox>
    </div>

    <template #footer>
      <template v-if="r && r.status === 'open' && canAct">
        <AppButton variant="secondary" @click="ask('WARN')">{{
          t('reports.actions.WARN')
        }}</AppButton>
        <AppButton variant="danger-soft" @click="ask('HIDE_CARD')">
          {{ t('reports.actions.HIDE_CARD') }}
        </AppButton>
        <AppButton @click="ask('CLOSE')">{{ t('reports.actions.CLOSE') }}</AppButton>
      </template>
      <AppButton v-else variant="secondary" @click="open = false">{{
        t('common.close')
      }}</AppButton>
    </template>
  </AppDrawer>

  <ConfirmDialog
    v-if="r && pending"
    v-model:open="confirmOpen"
    :title="t(`reports.confirm.${pending}.title`, { student: r.student.full_name })"
    :confirm-label="t(`reports.confirm.${pending}.confirm`)"
    :tone="pending === 'CLOSE' ? 'primary' : 'danger'"
    :busy="act.isPending.value"
    :error="confirmError"
    @confirm="act.mutate(pending!)"
  >
    {{ t(`reports.confirm.${pending}.body`) }}
  </ConfirmDialog>
</template>
