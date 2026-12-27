<script setup lang="ts">
/**
 * Terms (no Figma frame; the student frames say the end of the free course comes from the panel). Built
 * like the academic years page: every role reads, only `terms.manage` (super admin) adds and edits.
 */
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useQuery } from '@tanstack/vue-query'
import { Pencil } from 'lucide-vue-next'
import { listTerms, termKeys, type Term } from '@/api/terms'
import { useSessionStore } from '@/stores/session'
import { formatDate, formatNumber } from '@/lib/format'
import PageHeader from '@/components/ui/PageHeader.vue'
import DataTable, { type Column } from '@/components/ui/DataTable.vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppPill from '@/components/ui/AppPill.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import TermModal from './TermModal.vue'
import IconPlus from '@/assets/figma/plus.svg?component'

const { t } = useI18n()
const session = useSessionStore()
const canManage = computed(() => session.can('terms.manage'))

const query = useQuery({ queryKey: termKeys.all, queryFn: listTerms })
/** Without a running term no student can choose a free course. */
const noCurrent = computed(
  () => query.data.value !== undefined && !query.data.value.some((x) => x.state === 'current'),
)

const columns = computed<Column[]>(() => [
  { key: 'name', label: t('terms.columns.name') },
  { key: 'starts', label: t('terms.columns.starts') },
  { key: 'ends', label: t('terms.columns.ends') },
  { key: 'state', label: t('terms.columns.state') },
  { key: 'courses', label: t('terms.columns.courses') },
  ...(canManage.value
    ? [
        {
          key: 'actions',
          label: t('terms.columns.actions'),
          hideLabel: true,
          align: 'end' as const,
        },
      ]
    : []),
])
const rowKey = (x: Term) => x.id
const tone = { current: 'succ', upcoming: 'warn', ended: 'neu' } as const

const modalOpen = ref(false)
const editing = ref<Term | null>(null)
function openModal(term: Term | null) {
  editing.value = term
  modalOpen.value = true
}
</script>

<template>
  <PageHeader :title="t('terms.title')" :description="t('terms.description')">
    <template v-if="canManage" #actions>
      <AppButton @click="openModal(null)">
        <template #icon><FigmaIcon :icon="IconPlus" class="size-4" /></template>
        {{ t('terms.add') }}
      </AppButton>
    </template>
  </PageHeader>

  <NoteBox v-if="noCurrent" tone="warn">{{ t('terms.noCurrent') }}</NoteBox>
  <DataTable
    :columns="columns"
    :rows="query.data.value ?? []"
    :row-key="rowKey"
    :caption="t('terms.title')"
    :loading="query.isPending.value"
    :error="query.error.value"
    :empty-text="t('terms.empty')"
    @retry="query.refetch()"
  >
    <template #cell-name="{ row }">
      <span class="type-td-strong text-primary">{{ row.name_ar }}</span>
    </template>
    <template #cell-starts="{ row }">{{ formatDate(row.starts_on) }}</template>
    <template #cell-ends="{ row }">{{ formatDate(row.ends_on) }}</template>
    <template #cell-state="{ row }">
      <AppPill :tone="tone[row.state]">{{ t(`terms.states.${row.state}`) }}</AppPill>
    </template>
    <template #cell-courses="{ row }">{{ formatNumber(row.free_courses_count) }}</template>
    <template #cell-actions="{ row }">
      <span class="flex justify-end">
        <AppButton
          variant="secondary"
          size="sm"
          :aria-label="`${t('terms.edit')}: ${row.name_ar}`"
          @click="openModal(row)"
        >
          <template #icon><Pencil :size="15" :stroke-width="1.8" aria-hidden="true" /></template>
          {{ t('terms.edit') }}
        </AppButton>
      </span>
    </template>
  </DataTable>
  <p v-if="!canManage" class="type-meta text-muted">{{ t('terms.readOnly') }}</p>

  <TermModal v-if="canManage" v-model:open="modalOpen" :term="editing" />
</template>
