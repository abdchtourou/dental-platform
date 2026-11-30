<script setup lang="ts">
/**
 * Batches tab (Figma frames 06 and 10, PRD 09-UNI): the batches table filtered by this university.
 * Actions open the batch on the batches page, built in F2. Empty without a tier: frame 10.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { BatchRow, University } from '@/api/catalog'
import { formatNumber } from '@/lib/format'
import DataTable, { type Column } from '@/components/ui/DataTable.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import AppButton from '@/components/ui/AppButton.vue'
import BatchStagePill from '@/components/domain/BatchStagePill.vue'
import BatchActionButton from '@/components/domain/BatchActionButton.vue'

const props = defineProps<{
  university: University
  batches: BatchRow[]
  loading: boolean
  error: unknown
  canCreate: boolean
  canManage: boolean
}>()
const emit = defineEmits<{ create: []; open: [id: number]; needTier: []; retry: [] }>()
const { t } = useI18n()

const hasTiers = computed(() => props.university.counts.tiers > 0)
const columns = computed<Column[]>(() => [
  { key: 'code', label: t('batchesTab.columns.code') },
  { key: 'tier', label: t('batchesTab.columns.tier') },
  { key: 'quantity', label: t('batchesTab.columns.quantity') },
  { key: 'stage', label: t('batchesTab.columns.stage') },
  { key: 'office', label: t('batchesTab.columns.office') },
  { key: 'action', label: t('batchesTab.columns.action'), hideLabel: true },
])
const rowKey = (b: BatchRow) => b.id
</script>

<template>
  <EmptyState v-if="!hasTiers" :message="t('batchesTab.needTier')">
    <template v-if="canManage" #action>
      <AppButton @click="emit('needTier')">{{ t('batchesTab.needTierAction') }}</AppButton>
    </template>
  </EmptyState>
  <DataTable
    v-else
    :columns="columns"
    :rows="batches"
    :row-key="rowKey"
    :caption="t('batchesTab.caption')"
    :loading="loading"
    :error="error"
    @retry="emit('retry')"
  >
    <template #empty>
      <div class="flex flex-col items-center gap-3">
        <span>{{ t('batchesTab.emptyText') }}</span>
        <AppButton v-if="canCreate" @click="emit('create')">{{
          t('batchesTab.emptyAction')
        }}</AppButton>
      </div>
    </template>
    <template #cell-code="{ row }">
      <span class="type-mono-id text-primary" dir="ltr">{{ row.code }}</span>
    </template>
    <template #cell-tier="{ row }">{{ row.tier.name }}</template>
    <template #cell-quantity="{ row }">{{ formatNumber(row.quantity) }}</template>
    <template #cell-stage="{ row }"><BatchStagePill :stage="row.stage" /></template>
    <template #cell-office="{ row }">{{ row.office?.name ?? '—' }}</template>
    <template #cell-action="{ row }">
      <BatchActionButton :row="row" @open="emit('open', row.id)" />
    </template>
  </DataTable>
</template>
