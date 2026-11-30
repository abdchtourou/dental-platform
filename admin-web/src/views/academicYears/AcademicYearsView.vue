<script setup lang="ts">
/**
 * Academic years (no Figma frame; built from the tokens like the other setup tables, design question
 * #121). Every role reads the list; only `academic_years.manage` (super admin) sees «سنة جديدة» and the
 * row edit buttons. Columns: Arabic name, code (left-to-right, mono), order, active state, how many
 * courses and students use the year. No delete.
 */
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useQuery } from '@tanstack/vue-query'
import { Pencil } from 'lucide-vue-next'
import { academicYearKeys, listAcademicYears, type AcademicYear } from '@/api/academicYears'
import { useSessionStore } from '@/stores/session'
import { formatNumber } from '@/lib/format'
import PageHeader from '@/components/ui/PageHeader.vue'
import DataTable, { type Column } from '@/components/ui/DataTable.vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppPill from '@/components/ui/AppPill.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import AcademicYearModal from './AcademicYearModal.vue'
import IconPlus from '@/assets/figma/plus.svg?component'

const { t } = useI18n()
const session = useSessionStore()
const canManage = computed(() => session.can('academic_years.manage'))

const query = useQuery({ queryKey: academicYearKeys.all, queryFn: listAcademicYears })

const columns = computed<Column[]>(() => [
  { key: 'name', label: t('academicYears.columns.name') },
  { key: 'code', label: t('academicYears.columns.code') },
  { key: 'order', label: t('academicYears.columns.order'), class: 'max-lg:hidden' },
  { key: 'status', label: t('academicYears.columns.status') },
  { key: 'courses', label: t('academicYears.columns.courses') },
  { key: 'students', label: t('academicYears.columns.students') },
  ...(canManage.value
    ? [
        {
          key: 'actions',
          label: t('academicYears.columns.actions'),
          hideLabel: true,
          align: 'end' as const,
        },
      ]
    : []),
])
const rowKey = (y: AcademicYear) => y.id

const modalOpen = ref(false)
const editing = ref<AcademicYear | null>(null)
function openCreate() {
  editing.value = null
  modalOpen.value = true
}
function openEdit(year: AcademicYear) {
  editing.value = year
  modalOpen.value = true
}
</script>

<template>
  <PageHeader :title="t('academicYears.title')" :description="t('academicYears.description')">
    <template v-if="canManage" #actions>
      <AppButton @click="openCreate">
        <template #icon><FigmaIcon :icon="IconPlus" class="size-4" /></template>
        {{ t('academicYears.add') }}
      </AppButton>
    </template>
  </PageHeader>

  <DataTable
    :columns="columns"
    :rows="query.data.value ?? []"
    :row-key="rowKey"
    :caption="t('academicYears.caption')"
    :loading="query.isPending.value"
    :error="query.error.value"
    :empty-text="t('academicYears.empty')"
    @retry="query.refetch()"
  >
    <template #cell-name="{ row }">
      <span class="type-td-strong text-primary">{{ row.name_ar }}</span>
    </template>
    <template #cell-code="{ row }">
      <bdi dir="ltr" class="type-mono text-secondary">{{ row.code }}</bdi>
    </template>
    <template #cell-order="{ row }">{{ formatNumber(row.sort_order) }}</template>
    <template #cell-status="{ row }">
      <AppPill :tone="row.is_active ? 'succ' : 'neu'" data-testid="year-status">
        {{ row.is_active ? t('academicYears.active') : t('academicYears.inactive') }}
      </AppPill>
    </template>
    <template #cell-courses="{ row }">{{ formatNumber(row.courses_count) }}</template>
    <template #cell-students="{ row }">{{ formatNumber(row.students_count) }}</template>
    <template #cell-actions="{ row }">
      <span class="flex justify-end">
        <AppButton
          variant="secondary"
          size="sm"
          :aria-label="`${t('academicYears.edit')}: ${row.name_ar}`"
          @click="openEdit(row)"
        >
          <template #icon><Pencil :size="15" :stroke-width="1.8" aria-hidden="true" /></template>
          {{ t('academicYears.edit') }}
        </AppButton>
      </span>
    </template>
  </DataTable>
  <p v-if="!canManage" class="type-meta text-muted">{{ t('academicYears.readOnly') }}</p>

  <AcademicYearModal v-if="canManage" v-model:open="modalOpen" :year="editing" />
</template>
