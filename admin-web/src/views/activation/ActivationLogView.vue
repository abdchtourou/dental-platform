<script setup lang="ts">
/**
 * Activation log (Figma frames 55–57, PRD 02-LOG). Every role. Fraud alerts on top, then the result
 * chips (الكل / الفاشلة / الناجحة), more filters (university, device id, date range, serial) and the
 * table, newest first, paginated. Every filter lives in the URL so a view can be shared. Serials link to
 * the card lookup. The API never returns a code or a hash and the page never asks for one.
 */
import { computed, reactive, watch } from 'vue'
import { useRoute, useRouter, type LocationQueryRaw } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { keepPreviousData, useQuery } from '@tanstack/vue-query'
import {
  listActivationAttempts,
  monitoringKeys,
  type ActivationAttempt,
  type AttemptFilters,
} from '@/api/monitoring'
import { catalogKeys, listUniversities } from '@/api/catalog'
import { toLatinDigits } from '@/lib/digits'
import { formatDate, formatTime } from '@/lib/format'
import { canonicalSerial, isValidSerial } from '@/lib/serial'
import { deviceLabel, isDateRangeValid } from '@/lib/verification'
import PageHeader from '@/components/ui/PageHeader.vue'
import FilterChips from '@/components/ui/FilterChips.vue'
import DataTable, { type Column } from '@/components/ui/DataTable.vue'
import AppPill from '@/components/ui/AppPill.vue'
import AppButton from '@/components/ui/AppButton.vue'
import FormField from '@/components/ui/FormField.vue'
import TextInput from '@/components/ui/TextInput.vue'
import SelectInput from '@/components/ui/SelectInput.vue'
import FraudAlerts from './FraudAlerts.vue'

type Result = 'all' | 'failed' | 'success'
const RESULTS: Result[] = ['all', 'failed', 'success']
const ALL_UNIVERSITIES = 'all'

const route = useRoute()
const router = useRouter()
const { t, te } = useI18n()

function str(key: string): string {
  const v = route.query[key]
  return typeof v === 'string' ? v : ''
}

const result = computed<Result>({
  get: () => {
    const r = str('result')
    return (RESULTS as string[]).includes(r) ? (r as Result) : 'all'
  },
  set: (value) => setQuery({ result: value === 'all' ? undefined : value }),
})
const page = computed<number>({
  get: () => Math.max(1, Number(route.query.page) || 1),
  set: (value) =>
    void router.replace({ query: { ...route.query, page: value > 1 ? String(value) : undefined } }),
})

function setQuery(patch: LocationQueryRaw) {
  void router.replace({ query: { ...route.query, ...patch, page: undefined } })
}

/** Filters sent to the API, read from the URL (the single source of truth). */
const filters = computed<AttemptFilters>(() => {
  const f: AttemptFilters = {}
  if (result.value !== 'all') f.success = result.value === 'success'
  const uni = Number(str('university_id'))
  if (Number.isInteger(uni) && uni > 0) f.university_id = uni
  if (str('device')) f.device_id = str('device')
  if (/^\d{4}-\d{2}-\d{2}$/.test(str('from'))) f.from = str('from')
  if (/^\d{4}-\d{2}-\d{2}$/.test(str('to'))) f.to = str('to')
  if (str('q')) f.q = str('q')
  return f
})
const hasExtraFilters = computed(() =>
  ['university_id', 'device', 'from', 'to', 'q'].some((k) => str(k) !== ''),
)

// The form edits a draft; «تطبيق» writes it to the URL.
const draft = reactive({ university: ALL_UNIVERSITIES, device: '', from: '', to: '', serial: '' })
function syncDraft() {
  draft.university = str('university_id') || ALL_UNIVERSITIES
  draft.device = str('device')
  draft.from = str('from')
  draft.to = str('to')
  draft.serial = str('q')
}
watch(() => route.query, syncDraft, { immediate: true })
const dateError = computed(() =>
  isDateRangeValid(draft.from, draft.to) ? null : t('activationLog.filters.dateOrder'),
)

function apply() {
  if (dateError.value) return
  const serial = toLatinDigits(draft.serial.trim())
  setQuery({
    university_id: draft.university === ALL_UNIVERSITIES ? undefined : draft.university,
    device: draft.device.trim() || undefined,
    from: draft.from || undefined,
    to: draft.to || undefined,
    q: serial ? (canonicalSerial(serial) ?? serial.toUpperCase()) : undefined,
  })
}
function clearFilters() {
  setQuery({
    university_id: undefined,
    device: undefined,
    from: undefined,
    to: undefined,
    q: undefined,
  })
}
function filterByDevice(deviceId: string) {
  setQuery({ device: deviceId })
}

const universities = useQuery({
  queryKey: catalogKeys.allUniversities,
  queryFn: () => listUniversities(1, 100),
})
const universityOptions = computed(() => [
  { value: ALL_UNIVERSITIES, label: t('activationLog.filters.allUniversities') },
  ...(universities.data.value?.data ?? []).map((u) => ({ value: String(u.id), label: u.name })),
])

const query = useQuery({
  queryKey: computed(() => monitoringKeys.attempts(filters.value, page.value)),
  queryFn: () => listActivationAttempts(filters.value, page.value),
  placeholderData: keepPreviousData,
})

const chips = computed(() =>
  RESULTS.map((r) => ({ value: r, label: t(`activationLog.results.${r}`) })),
)

const columns = computed<Column[]>(() => [
  { key: 'at', label: t('activationLog.columns.at') },
  { key: 'student', label: t('activationLog.columns.student') },
  { key: 'card', label: t('activationLog.columns.card') },
  { key: 'method', label: t('activationLog.columns.method'), class: 'max-lg:hidden' },
  { key: 'result', label: t('activationLog.columns.result') },
  { key: 'reason', label: t('activationLog.columns.reason') },
  { key: 'device', label: t('activationLog.columns.device'), align: 'end' },
])

function serialOf(a: ActivationAttempt) {
  return a.card_serial ?? a.serial_input
}
function reasonLabel(a: ActivationAttempt) {
  if (a.success || !a.failure_code) return '—'
  return te(`activationLog.failures.${a.failure_code}`)
    ? t(`activationLog.failures.${a.failure_code}`)
    : t('activationLog.failures.unknown', { code: a.failure_code })
}
const rowKey = (a: ActivationAttempt) => a.id
</script>

<template>
  <PageHeader :title="t('activationLog.title')" :description="t('activationLog.description')" />

  <FraudAlerts />

  <FilterChips v-model="result" :options="chips" :label="t('activationLog.filtersLabel')" />

  <form
    class="flex flex-wrap items-start gap-3 rounded-xl border border-soft bg-surface p-4 shadow-card [&>*]:min-w-[150px] [&>*]:flex-1"
    :aria-label="t('activationLog.moreFilters')"
    role="search"
    novalidate
    @submit.prevent="apply"
  >
    <FormField v-slot="{ id }" :label="t('activationLog.filters.university')">
      <SelectInput :id="id" v-model="draft.university" :options="universityOptions" />
    </FormField>
    <FormField v-slot="{ id }" :label="t('activationLog.filters.device')">
      <TextInput :id="id" v-model="draft.device" ltr mono autocomplete="off" maxlength="191" />
    </FormField>
    <FormField v-slot="{ id, describedBy, invalid }" :label="t('activationLog.filters.from')">
      <TextInput
        :id="id"
        v-model="draft.from"
        type="date"
        :invalid="invalid"
        :aria-describedby="describedBy"
      />
    </FormField>
    <FormField
      v-slot="{ id, describedBy, invalid }"
      :label="t('activationLog.filters.to')"
      :error="dateError"
    >
      <TextInput
        :id="id"
        v-model="draft.to"
        type="date"
        :min="draft.from || undefined"
        :invalid="invalid"
        :aria-describedby="describedBy"
      />
    </FormField>
    <FormField v-slot="{ id }" :label="t('activationLog.filters.serial')">
      <TextInput
        :id="id"
        v-model="draft.serial"
        ltr
        mono
        autocomplete="off"
        maxlength="100"
        placeholder="DMS-002400"
      />
    </FormField>
    <div class="flex flex-none! items-end gap-2 self-end">
      <AppButton type="submit">{{ t('activationLog.filters.apply') }}</AppButton>
      <AppButton v-if="hasExtraFilters" variant="secondary" @click="clearFilters">
        {{ t('activationLog.filters.clear') }}
      </AppButton>
    </div>
  </form>

  <DataTable
    :columns="columns"
    :rows="query.data.value?.data ?? []"
    :row-key="rowKey"
    :caption="t('activationLog.caption')"
    :loading="query.isPending.value"
    :error="query.error.value"
    :meta="query.data.value?.meta ?? null"
    :empty-text="
      result === 'all' && !hasExtraFilters
        ? t('activationLog.empty')
        : t('activationLog.emptyFilter')
    "
    @page="page = $event"
    @retry="query.refetch()"
  >
    <template #cell-at="{ row }">
      <time :datetime="row.at ?? undefined" class="flex flex-col leading-tight">
        <span class="type-td-strong text-primary">{{ formatTime(row.at) }}</span>
        <span class="type-meta text-muted">{{ formatDate(row.at) }}</span>
      </time>
    </template>
    <template #cell-student="{ row }">{{ row.student?.full_name ?? '—' }}</template>
    <template #cell-card="{ row }">
      <RouterLink
        v-if="isValidSerial(serialOf(row))"
        :to="{ name: 'card-lookup', query: { q: canonicalSerial(serialOf(row)) ?? serialOf(row) } }"
        class="focus-ring type-mono text-brand-text underline"
        dir="ltr"
      >
        {{ serialOf(row) }}
      </RouterLink>
      <span v-else class="type-mono" dir="ltr">{{ serialOf(row) || '—' }}</span>
    </template>
    <template #cell-method="{ row }">
      {{
        row.method === 'manual' ? t('activationLog.methods.manual') : t('activationLog.methods.qr')
      }}
    </template>
    <template #cell-result="{ row }">
      <AppPill :tone="row.success ? 'succ' : 'err'">
        {{ row.success ? t('activationLog.success') : t('activationLog.failed') }}
      </AppPill>
    </template>
    <template #cell-reason="{ row }">{{ reasonLabel(row) }}</template>
    <template #cell-device="{ row }">
      <button
        v-if="row.device_id"
        type="button"
        class="focus-ring rounded-xs type-mono text-secondary hover:text-brand-text hover:underline"
        dir="ltr"
        :title="row.device_id"
        :aria-label="t('activationLog.filterDevice', { device: row.device_id })"
        @click="filterByDevice(row.device_id!)"
      >
        {{ deviceLabel(row.platform, row.device_id) }}
      </button>
      <span v-else class="text-muted">—</span>
    </template>
  </DataTable>
</template>
