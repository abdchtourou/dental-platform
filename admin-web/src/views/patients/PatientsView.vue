<script setup lang="ts">
/**
 * Patients and reports (Figma frames 58–60, PRD 02-PAT). Every role reads. Four stat cards, the booking
 * rules (static copy from the frame, matching docs/booking_rules.md), the reports card (status filter,
 * open count, pagination; /patients/:reportId opens the drawer) and the patients table.
 *
 * Privacy: the patient search text stays in component state, never in the URL. The report status filter
 * (not personal) lives in ?reports=. Bookings are read-only: status only, no action anywhere.
 */
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { keepPreviousData, useQuery } from '@tanstack/vue-query'
import { Activity, Clock, Flag, Hand, Heart, Lock, Search, ShieldPlus } from 'lucide-vue-next'
import {
  getPatientStats,
  listPatients,
  listReports,
  patientKeys,
  type PatientRow,
  type ReportFilter,
  type ReportRow,
} from '@/api/patients'
import { toLatinDigits } from '@/lib/digits'
import { formatNumber, formatRelative } from '@/lib/format'
import PageHeader from '@/components/ui/PageHeader.vue'
import StatCard from '@/components/ui/StatCard.vue'
import FilterChips from '@/components/ui/FilterChips.vue'
import DataTable, { type Column } from '@/components/ui/DataTable.vue'
import AppPill, { type PillTone } from '@/components/ui/AppPill.vue'
import AppButton from '@/components/ui/AppButton.vue'
import LoadingState from '@/components/ui/LoadingState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import ReportDrawer from './ReportDrawer.vue'

const FILTERS: ReportFilter[] = ['all', 'open', 'closed']

const route = useRoute()
const router = useRouter()
const { t, te } = useI18n()

// ---- stats ----------------------------------------------------------------------------------
const stats = useQuery({ queryKey: patientKeys.stats, queryFn: getPatientStats })
const statCards = computed(() => {
  const s = stats.data.value
  return [
    { key: 'registered', icon: Heart, value: s?.registered_patients },
    { key: 'active', icon: Activity, value: s?.active_bookings },
    { key: 'expired', icon: Clock, value: s?.expired_last_7_days },
    { key: 'reports', icon: Flag, value: s?.open_reports },
  ]
})

const rules = [
  { key: 'reply', icon: Clock },
  { key: 'one', icon: Heart },
  { key: 'cancel', icon: Flag },
  { key: 'phones', icon: Lock },
  { key: 'medical', icon: ShieldPlus },
]

// ---- reports --------------------------------------------------------------------------------
const reportFilter = computed<ReportFilter>({
  get: () => {
    const v = route.query.reports
    return typeof v === 'string' && (FILTERS as string[]).includes(v) ? (v as ReportFilter) : 'all'
  },
  set: (value) =>
    void router.replace({
      query: { ...route.query, reports: value === 'all' ? undefined : value, rpage: undefined },
    }),
})
const reportPage = computed<number>({
  get: () => Math.max(1, Number(route.query.rpage) || 1),
  set: (v) =>
    void router.replace({ query: { ...route.query, rpage: v > 1 ? String(v) : undefined } }),
})
const reports = useQuery({
  queryKey: computed(() => patientKeys.reports(reportFilter.value, reportPage.value)),
  queryFn: () => listReports(reportFilter.value, reportPage.value),
  placeholderData: keepPreviousData,
})
const reportChips = computed(() =>
  FILTERS.map((f) => ({ value: f, label: t(`reports.filters.${f}`) })),
)
function typeLabel(type: string) {
  return te(`reports.types.${type}`)
    ? t(`reports.types.${type}`)
    : t('reports.types.unknown', { type })
}

const reportId = computed(() => (route.params.reportId ? Number(route.params.reportId) : null))
const drawerOpen = computed({
  get: () => reportId.value !== null,
  set: (v) => {
    if (!v) void router.push({ name: 'patients', query: route.query })
  },
})
function openReport(r: Pick<ReportRow, 'id'>) {
  void router.push({ name: 'patients', params: { reportId: r.id }, query: route.query })
}

// ---- patients -------------------------------------------------------------------------------
// Component state only (never the URL): a search can be a name or a phone number.
const searchInput = ref('')
const search = ref('')
const page = ref(1)
let timer: ReturnType<typeof setTimeout> | undefined
watch(searchInput, (value) => {
  clearTimeout(timer)
  timer = setTimeout(() => {
    search.value = toLatinDigits(value).trim()
    page.value = 1
  }, 300)
})
const patients = useQuery({
  queryKey: computed(() => patientKeys.list(search.value, page.value)),
  queryFn: () => listPatients(search.value, page.value),
  placeholderData: keepPreviousData,
})
const columns = computed<Column[]>(() => [
  { key: 'name', label: t('patients.columns.name') },
  { key: 'city', label: t('patients.columns.city') },
  { key: 'alerts', label: t('patients.columns.alerts') },
  { key: 'last', label: t('patients.columns.last') },
  { key: 'cancellations', label: t('patients.columns.cancellations') },
])
const statusTone: Record<string, PillTone> = {
  pending: 'warn',
  accepted: 'succ',
  done: 'brand',
  rejected: 'err',
  cancelled: 'neu',
  expired: 'neu',
}
function bookingLabel(status: string) {
  return te(`bookingStatus.${status}`) ? t(`bookingStatus.${status}`) : status
}
const patientKey = (p: PatientRow) => p.id
</script>

<template>
  <PageHeader :title="t('patients.title')" :description="t('patients.description')" />

  <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4" data-testid="patient-stats">
    <StatCard
      v-for="card in statCards"
      :key="card.key"
      :label="t(`patients.stats.${card.key}`)"
      :value="formatNumber(card.value ?? 0)"
      :loading="stats.isPending.value"
      :data-testid="`stat-${card.key}`"
    >
      <template #icon>
        <component
          :is="card.icon"
          :size="18"
          :stroke-width="1.8"
          class="text-teal"
          aria-hidden="true"
        />
      </template>
    </StatCard>
  </div>
  <ErrorState v-if="stats.error.value" :error="stats.error.value" @retry="stats.refetch()" />

  <section
    class="flex flex-col gap-4 rounded-xl border border-soft bg-surface p-5 shadow-card"
    aria-labelledby="rules-title"
  >
    <h2 id="rules-title" class="type-section-title text-primary">
      {{ t('patients.rules.title') }}
    </h2>
    <ul class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
      <li
        v-for="rule in rules"
        :key="rule.key"
        class="flex items-start gap-3 rounded-md bg-mist-2 p-3.5"
      >
        <span
          class="grid size-9 shrink-0 place-items-center rounded-sm bg-mist text-brand-text"
          aria-hidden="true"
        >
          <component :is="rule.icon" :size="18" :stroke-width="1.8" />
        </span>
        <span class="flex flex-col gap-0.5">
          <span class="type-label-strong text-primary">{{
            t(`patients.rules.items.${rule.key}.title`)
          }}</span>
          <span class="type-meta text-muted">{{ t(`patients.rules.items.${rule.key}.body`) }}</span>
        </span>
      </li>
    </ul>
  </section>

  <div class="grid grid-cols-1 items-start gap-5 xl:grid-cols-2">
    <section
      class="flex flex-col gap-3.5 rounded-xl border border-soft bg-surface p-5 shadow-card"
      aria-labelledby="reports-title"
    >
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2.5">
          <h2 id="reports-title" class="type-section-title text-primary">
            {{ t('reports.title') }}
          </h2>
          <AppPill v-if="reports.data.value" tone="err" data-testid="open-reports">
            {{ t('reports.openCount', { count: formatNumber(reports.data.value.open_count) }) }}
          </AppPill>
        </div>
        <FilterChips
          v-model="reportFilter"
          :options="reportChips"
          :label="t('reports.filtersLabel')"
        />
      </div>
      <LoadingState v-if="reports.isPending.value" bare />
      <ErrorState
        v-else-if="reports.error.value"
        :error="reports.error.value"
        @retry="reports.refetch()"
      />
      <p
        v-else-if="(reports.data.value?.data ?? []).length === 0"
        class="py-6 text-center type-body text-muted"
      >
        {{ t(`reports.empty.${reportFilter}`) }}
      </p>
      <ul v-else class="flex flex-col gap-2.5">
        <li v-for="r in reports.data.value?.data ?? []" :key="r.id">
          <button
            type="button"
            :aria-current="r.id === reportId ? 'true' : undefined"
            class="focus-ring flex w-full items-start justify-between gap-3 rounded-lg bg-mist-2 p-4 text-start hover:bg-mist"
            :data-testid="`report-${r.id}`"
            @click="openReport(r)"
          >
            <span class="flex min-w-0 flex-col gap-1">
              <span class="type-section-title text-primary">{{ typeLabel(r.type) }}</span>
              <span class="type-supporting text-muted">
                {{
                  t('reports.meta', {
                    patient: r.patient.full_name,
                    student: r.student.full_name,
                    ago: formatRelative(r.created_at),
                  })
                }}
              </span>
            </span>
            <AppPill :tone="r.status === 'open' ? 'err' : 'neu'">{{
              t(`reports.status.${r.status}`)
            }}</AppPill>
          </button>
        </li>
      </ul>
      <nav
        v-if="reports.data.value && reports.data.value.meta.last_page > 1"
        :aria-label="t('table.pagination')"
        class="flex items-center justify-between gap-2 type-meta text-muted"
      >
        <span>{{
          t('table.pageOf', {
            page: formatNumber(reports.data.value.meta.page),
            last: formatNumber(reports.data.value.meta.last_page),
          })
        }}</span>
        <span class="flex gap-2">
          <AppButton
            variant="secondary"
            size="sm"
            :disabled="reportPage <= 1"
            @click="reportPage--"
          >
            {{ t('table.previous') }}
          </AppButton>
          <AppButton
            variant="secondary"
            size="sm"
            :disabled="reportPage >= reports.data.value.meta.last_page"
            @click="reportPage++"
          >
            {{ t('table.next') }}
          </AppButton>
        </span>
      </nav>
    </section>

    <section class="flex flex-col gap-3" aria-labelledby="patients-title">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 id="patients-title" class="sr-only">{{ t('patients.caption') }}</h2>
        <label class="relative block w-full sm:w-80">
          <span class="sr-only">{{ t('patients.search') }}</span>
          <Search
            :size="16"
            :stroke-width="1.8"
            class="pointer-events-none absolute start-3 top-1/2 -translate-y-1/2 text-muted"
            aria-hidden="true"
          />
          <input
            v-model="searchInput"
            type="search"
            autocomplete="off"
            maxlength="100"
            :placeholder="t('patients.searchPlaceholder')"
            :title="t('patients.searchHint')"
            class="focus-ring h-9.5 w-full rounded-md border border-input bg-surface ps-9 pe-3 type-body text-primary"
          />
        </label>
        <p class="flex items-center gap-1.5 type-meta text-muted">
          <Hand :size="14" :stroke-width="1.8" aria-hidden="true" />{{ t('patients.readOnly') }}
        </p>
      </div>
      <DataTable
        :columns="columns"
        :rows="patients.data.value?.data ?? []"
        :row-key="patientKey"
        :caption="t('patients.caption')"
        :loading="patients.isPending.value"
        :error="patients.error.value"
        :meta="patients.data.value?.meta ?? null"
        :min-width="560"
        :empty-text="search ? t('patients.emptyFilter') : t('patients.empty')"
        @page="page = $event"
        @retry="patients.refetch()"
      >
        <template #cell-name="{ row }">
          <span class="type-td-strong text-primary">{{ row.full_name }}</span>
        </template>
        <template #cell-alerts="{ row }">
          <AppPill v-if="row.medical_alerts.length" tone="err">{{
            row.medical_alerts.join('، ')
          }}</AppPill>
          <span v-else class="type-supporting text-muted">{{ t('patients.noAlerts') }}</span>
        </template>
        <template #cell-last="{ row }">
          <AppPill v-if="row.booking_blocked_until" tone="err">{{ t('patients.blocked') }}</AppPill>
          <span v-else-if="row.last_booking_status" class="flex flex-wrap items-center gap-1.5">
            <AppPill :tone="statusTone[row.last_booking_status] ?? 'neu'">
              {{ bookingLabel(row.last_booking_status) }}
            </AppPill>
            <span v-if="row.last_booking_student" class="type-supporting text-secondary">
              · {{ row.last_booking_student.full_name }}
            </span>
          </span>
          <span v-else class="type-supporting text-muted">{{ t('patients.noBooking') }}</span>
        </template>
        <template #cell-cancellations="{ row }">
          <span
            :class="[
              'type-td whitespace-nowrap',
              row.cancellation_limit_reached ? 'text-error' : 'text-secondary',
            ]"
            :title="row.cancellation_limit_reached ? t('patients.limitReached') : undefined"
            data-testid="cancellations"
          >
            <bdi dir="ltr">{{
              t('patients.cancellations', {
                count: formatNumber(row.monthly_cancellations.count),
                limit: formatNumber(row.monthly_cancellations.limit),
              })
            }}</bdi>
            <span v-if="row.cancellation_limit_reached" class="sr-only">
              · {{ t('patients.limitReached') }}</span
            >
          </span>
        </template>
      </DataTable>
    </section>
  </div>

  <ReportDrawer v-if="reportId !== null" :id="reportId" :key="reportId" v-model:open="drawerOpen" />
</template>
