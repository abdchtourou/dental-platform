<script setup lang="ts">
/**
 * Offices and distributors (Figma frames 37–40, PRD 05-FIN). Every role reads; the statement of the
 * selected office (/offices/:id) sits beside the list. Filters (not drawn): all / overdue / credit owed,
 * university and office-name search, all in the URL. The «متأخر» pill follows the server's rule
 * (balance > 0 and no settlement for the configured number of days).
 *
 * ?adjust=<signed amount>&reason=…&ref=… (from the batch drawer after disabling a delivered prepaid
 * batch) opens the adjustment form of that office prefilled; the admin still reviews and confirms.
 */
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter, type LocationQueryRaw } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { keepPreviousData, useQuery } from '@tanstack/vue-query'
import { financeKeys, listOffices, type OfficeFilters, type OfficeRow } from '@/api/finance'
import { catalogKeys, listUniversities } from '@/api/catalog'
import { useSessionStore } from '@/stores/session'
import { formatMoney } from '@/lib/format'
import { parseMoney } from '@/lib/money'
import PageHeader from '@/components/ui/PageHeader.vue'
import FilterChips from '@/components/ui/FilterChips.vue'
import DataTable, { type Column } from '@/components/ui/DataTable.vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppPill from '@/components/ui/AppPill.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import SelectInput from '@/components/ui/SelectInput.vue'
import TextInput from '@/components/ui/TextInput.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import AddOfficeModal from '@/views/universities/AddOfficeModal.vue'
import OfficeStatement from './OfficeStatement.vue'
import type { AdjustmentPrefill } from './AdjustmentModal.vue'
import IconPlus from '@/assets/figma/plus.svg?component'

type Chip = 'all' | 'overdue' | 'credit_owed'
const CHIPS: Chip[] = ['all', 'overdue', 'credit_owed']
const ALL = 'all'

const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const session = useSessionStore()

function str(key: string): string {
  const v = route.query[key]
  return typeof v === 'string' ? v : ''
}
function setQuery(patch: LocationQueryRaw) {
  void router.replace({ query: { ...route.query, ...patch, page: undefined } })
}

const chip = computed<Chip>({
  get: () => ((CHIPS as string[]).includes(str('filter')) ? (str('filter') as Chip) : 'all'),
  set: (value) => setQuery({ filter: value === 'all' ? undefined : value }),
})
const universityId = computed<string>({
  get: () => str('university_id') || ALL,
  set: (value) => setQuery({ university_id: value === ALL ? undefined : value }),
})
const page = computed<number>({
  get: () => Math.max(1, Number(route.query.page) || 1),
  set: (value) =>
    void router.replace({ query: { ...route.query, page: value > 1 ? String(value) : undefined } }),
})

// Office names are not personal data: the search may live in the URL (debounced).
const search = ref(str('q'))
let timer: ReturnType<typeof setTimeout> | undefined
watch(search, (value) => {
  clearTimeout(timer)
  timer = setTimeout(() => setQuery({ q: value.trim() || undefined }), 300)
})

const filters = computed<OfficeFilters>(() => {
  const f: OfficeFilters = {}
  if (str('q')) f.q = str('q')
  const uni = Number(str('university_id'))
  if (Number.isInteger(uni) && uni > 0) f.university_id = uni
  if (chip.value === 'overdue') f.overdue = true
  if (chip.value === 'credit_owed') f.credit_owed = true
  return f
})

const query = useQuery({
  queryKey: computed(() => financeKeys.list(filters.value, page.value)),
  queryFn: () => listOffices(filters.value, page.value),
  placeholderData: keepPreviousData,
})
const universities = useQuery({
  queryKey: catalogKeys.allUniversities,
  queryFn: () => listUniversities(1, 100),
})
const universityOptions = computed(() => [
  { value: ALL, label: t('finance.allUniversities') },
  ...(universities.data.value?.data ?? []).map((u) => ({ value: String(u.id), label: u.name })),
])
const chips = computed(() => CHIPS.map((c) => ({ value: c, label: t(`finance.filters.${c}`) })))

const columns = computed<Column[]>(() => [
  { key: 'name', label: t('finance.columns.name') },
  { key: 'university', label: t('finance.columns.university') },
  { key: 'deal', label: t('finance.columns.deal') },
  { key: 'balance', label: t('finance.columns.balance'), align: 'end' },
])

const selectedId = computed(() => (route.params.id ? Number(route.params.id) : null))
function openOffice(row: Pick<OfficeRow, 'id'>) {
  const { adjust: _a, reason: _r, ref: _f, ...rest } = route.query
  void router.push({ name: 'offices', params: { id: row.id }, query: rest })
}

/** Prefilled adjustment from the batch drawer (never posted without the admin's confirmation). */
const prefill = computed<AdjustmentPrefill | null>(() => {
  const amount = parseMoney(str('adjust'), { signed: true })
  if (amount === null || amount === 0 || selectedId.value === null) return null
  return {
    direction: amount < 0 ? 'decrease' : 'increase',
    amount: Math.abs(amount),
    reason: str('reason').slice(0, 255),
    ref: str('ref').slice(0, 100) || null,
  }
})
function clearPrefill() {
  const { adjust: _a, reason: _r, ref: _f, ...rest } = route.query
  void router.replace({ query: rest })
}

const addOpen = ref(false)
const rowKey = (o: OfficeRow) => o.id
</script>

<template>
  <PageHeader :title="t('finance.title')" :description="t('finance.description')">
    <template v-if="session.can('catalog.manage')" #actions>
      <AppButton @click="addOpen = true">
        <template #icon><FigmaIcon :icon="IconPlus" class="size-4" /></template>
        {{ t('finance.addOffice') }}
      </AppButton>
    </template>
  </PageHeader>

  <div class="flex flex-wrap items-end gap-3">
    <FilterChips v-model="chip" :options="chips" :label="t('finance.filtersLabel')" />
    <div class="ms-auto flex flex-wrap items-end gap-2">
      <div class="w-52">
        <SelectInput
          v-model="universityId"
          :options="universityOptions"
          size="sm"
          :aria-label="t('finance.university')"
        />
      </div>
      <div class="w-52">
        <TextInput
          v-model="search"
          type="search"
          class="h-9.5!"
          :placeholder="t('finance.searchPlaceholder')"
          :aria-label="t('finance.search')"
          maxlength="100"
        />
      </div>
    </div>
  </div>

  <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-2">
    <DataTable
      :columns="columns"
      :rows="query.data.value?.data ?? []"
      :row-key="rowKey"
      :caption="t('finance.caption')"
      :loading="query.isPending.value"
      :error="query.error.value"
      :meta="query.data.value?.meta ?? null"
      :selected-key="selectedId"
      :min-width="460"
      :empty-text="
        chip === 'all' && !filters.q && !filters.university_id
          ? t('finance.empty')
          : t('finance.emptyFilter')
      "
      clickable
      @row-click="openOffice"
      @page="page = $event"
      @retry="query.refetch()"
    >
      <template #cell-name="{ row }">
        <span class="flex flex-wrap items-center gap-2">
          <span class="type-td-strong text-primary">{{ row.name }}</span>
          <AppPill v-if="row.overdue" tone="err">{{ t('finance.overdue') }}</AppPill>
        </span>
      </template>
      <template #cell-university="{ row }">{{ row.university.name }}</template>
      <template #cell-deal="{ row }">{{ t(`offices.deal.${row.deal_type}`) }}</template>
      <template #cell-balance="{ row }">
        <span v-if="row.balance > 0" class="whitespace-nowrap">{{ formatMoney(row.balance) }}</span>
        <span v-else-if="row.balance < 0" class="whitespace-nowrap text-brand-text">
          {{ t('finance.creditShort', { amount: formatMoney(-row.balance) }) }}
        </span>
        <span v-else>—</span>
      </template>
    </DataTable>

    <OfficeStatement
      v-if="selectedId !== null"
      :id="selectedId"
      :prefill="prefill"
      @prefill-used="clearPrefill"
    />
    <EmptyState v-else>{{ t('finance.pickOne') }}</EmptyState>
  </div>

  <AddOfficeModal v-if="session.can('catalog.manage')" v-model:open="addOpen" />
</template>
