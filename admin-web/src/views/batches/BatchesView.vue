<script setup lang="ts">
/**
 * Batches (Figma frames 17–20, PRD 01-BAT): filter chips with counts, the table with the activation
 * counter and the next step per batch. /batches/:id opens the batch drawer, ?new=1 the wizard
 * (?university_id= preselects a university, e.g. from the university page).
 */
import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useQuery, keepPreviousData } from '@tanstack/vue-query'
import { Printer } from 'lucide-vue-next'
import type { BatchFilter, BatchRow } from '@/api/catalog'
import { batchKeys, listBatches } from '@/api/batches'
import { useSessionStore } from '@/stores/session'
import { formatNumber } from '@/lib/format'
import PageHeader from '@/components/ui/PageHeader.vue'
import FilterChips from '@/components/ui/FilterChips.vue'
import DataTable, { type Column } from '@/components/ui/DataTable.vue'
import AppButton from '@/components/ui/AppButton.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import BatchStagePill from '@/components/domain/BatchStagePill.vue'
import BatchActionButton from '@/components/domain/BatchActionButton.vue'
import BatchDrawer from './BatchDrawer.vue'
import NewBatchWizard from './NewBatchWizard.vue'
import IconPlus from '@/assets/figma/plus.svg?component'

const FILTERS: BatchFilter[] = [
  'all',
  'awaiting_approval',
  'awaiting_print',
  'awaiting_delivery',
  'at_offices',
]

const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const session = useSessionStore()
const canCreate = computed(() => session.can('batches.create'))

const filter = computed<BatchFilter>({
  get: () => {
    const f = route.query.filter
    return typeof f === 'string' && (FILTERS as string[]).includes(f) ? (f as BatchFilter) : 'all'
  },
  set: (value) =>
    void router.replace({
      query: { ...route.query, filter: value === 'all' ? undefined : value, page: undefined },
    }),
})
const page = computed<number>({
  get: () => Math.max(1, Number(route.query.page) || 1),
  set: (value) =>
    void router.replace({ query: { ...route.query, page: value > 1 ? String(value) : undefined } }),
})

const query = useQuery({
  queryKey: computed(() => batchKeys.list(filter.value, page.value)),
  queryFn: () => listBatches(filter.value, page.value),
  placeholderData: keepPreviousData,
})

const chips = computed(() => {
  const counts = query.data.value?.counts
  // «بانتظار الموافقة» is not drawn in Figma: shown only while large batches wait (design_questions #36).
  return FILTERS.filter(
    (f) => f !== 'awaiting_approval' || (counts?.awaiting_approval ?? 0) > 0 || filter.value === f,
  ).map((f) => ({ value: f, label: t(`batches.filters.${f}`), count: counts?.[f] ?? null }))
})

const columns = computed<Column[]>(() => [
  { key: 'code', label: t('batches.columns.code') },
  { key: 'university', label: t('batches.columns.university') },
  { key: 'tier', label: t('batches.columns.tier'), class: 'max-lg:hidden' },
  { key: 'quantity', label: t('batches.columns.quantity') },
  { key: 'stage', label: t('batches.columns.stage') },
  { key: 'office', label: t('batches.columns.office') },
  { key: 'activated', label: t('batches.columns.activated'), class: 'max-lg:hidden' },
  { key: 'next', label: t('batches.columns.next') },
])

const drawerId = computed(() => (route.params.id ? Number(route.params.id) : null))
const drawerOpen = computed({
  get: () => drawerId.value !== null,
  set: (open) => {
    if (!open) void router.push({ name: 'batches', query: route.query })
  },
})
function openBatch(row: Pick<BatchRow, 'id'>) {
  void router.push({ name: 'batches', params: { id: row.id }, query: route.query })
}

const wizardOpen = computed({
  get: () => route.query.new === '1' && canCreate.value,
  set: (open) => {
    const { new: _n, university_id: _u, ...rest } = route.query
    void router.replace({ query: open ? { ...rest, new: '1' } : rest })
  },
})
const presetUniversity = computed(() => {
  const id = Number(route.query.university_id)
  return Number.isInteger(id) && id > 0 ? id : null
})

function created(id: number) {
  void router.push({ name: 'batches', params: { id } })
}

const rowKey = (b: BatchRow) => b.id
</script>

<template>
  <PageHeader :title="t('batches.title')" :description="t('batches.description')">
    <template v-if="canCreate" #actions>
      <AppButton variant="secondary" :to="{ name: 'print-cards' }">
        <template #icon><Printer :size="18" :stroke-width="1.8" aria-hidden="true" /></template>
        {{ t('batches.showCards') }}
      </AppButton>
      <AppButton @click="wizardOpen = true">
        <template #icon><FigmaIcon :icon="IconPlus" class="size-4" /></template>
        {{ t('batches.new') }}
      </AppButton>
    </template>
  </PageHeader>

  <FilterChips v-model="filter" :options="chips" :label="t('batches.filtersLabel')" />

  <DataTable
    :columns="columns"
    :rows="query.data.value?.data ?? []"
    :row-key="rowKey"
    :caption="t('batches.caption')"
    :loading="query.isPending.value"
    :error="query.error.value"
    :meta="query.data.value?.meta ?? null"
    :selected-key="drawerId"
    :empty-text="filter === 'all' ? t('batches.empty') : t('batches.emptyFilter')"
    clickable
    @row-click="openBatch"
    @page="page = $event"
    @retry="query.refetch()"
  >
    <template #cell-code="{ row }">
      <span class="type-mono-id text-primary" dir="ltr">{{ row.code }}</span>
    </template>
    <template #cell-university="{ row }">{{ row.university.name }}</template>
    <template #cell-tier="{ row }">{{ row.tier.name }}</template>
    <template #cell-quantity="{ row }">{{ formatNumber(row.quantity) }}</template>
    <template #cell-stage="{ row }"><BatchStagePill :stage="row.stage" /></template>
    <template #cell-office="{ row }">{{ row.office?.name ?? '—' }}</template>
    <template #cell-activated="{ row }">
      <template v-if="row.stage === 'delivered' || row.stage === 'disabled'">
        {{
          t('batches.activatedOf', {
            count: formatNumber(row.activated.count),
            total: formatNumber(row.activated.total),
          })
        }}
      </template>
      <template v-else>—</template>
    </template>
    <template #cell-next="{ row }">
      <BatchActionButton :row="row" @open="openBatch(row)" />
    </template>
  </DataTable>

  <BatchDrawer v-if="drawerId !== null" :id="drawerId" v-model:open="drawerOpen" />
  <NewBatchWizard
    v-model:open="wizardOpen"
    :preset-university-id="presetUniversity"
    @created="created"
  />
</template>
