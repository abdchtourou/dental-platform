<script setup lang="ts">
/** Universities table (Figma frame 03, PRD 01-UNI). Rows open the university page. */
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useQuery, keepPreviousData } from '@tanstack/vue-query'
import { catalogKeys, listUniversities, type University } from '@/api/catalog'
import { useSessionStore } from '@/stores/session'
import { formatNumber } from '@/lib/format'
import PageHeader from '@/components/ui/PageHeader.vue'
import DataTable, { type Column } from '@/components/ui/DataTable.vue'
import AppButton from '@/components/ui/AppButton.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import UniversityStatusPill from '@/components/domain/UniversityStatusPill.vue'
import AddUniversityModal from './AddUniversityModal.vue'
import IconPlus from '@/assets/figma/plus.svg?component'

const { t } = useI18n()
const router = useRouter()
const session = useSessionStore()
const canManage = computed(() => session.can('catalog.manage'))

const page = ref(1)
const query = useQuery({
  queryKey: computed(() => catalogKeys.universities(page.value)),
  queryFn: () => listUniversities(page.value),
  placeholderData: keepPreviousData,
})

const columns = computed<Column[]>(() => [
  { key: 'name', label: t('universities.columns.name') },
  { key: 'city', label: t('universities.columns.city') },
  { key: 'prefix', label: t('universities.columns.prefix'), class: 'max-lg:hidden' },
  { key: 'courses', label: t('universities.columns.courses') },
  { key: 'tiers', label: t('universities.columns.tiers'), class: 'max-lg:hidden' },
  { key: 'offices', label: t('universities.columns.offices'), class: 'max-lg:hidden' },
  { key: 'setup', label: t('universities.columns.setup') },
  { key: 'status', label: t('universities.columns.status') },
])

const addOpen = ref(false)
const rowKey = (u: University) => u.id

function open(u: University) {
  void router.push({ name: 'university', params: { id: u.id } })
}
</script>

<template>
  <PageHeader :title="t('universities.title')" :description="t('universities.description')">
    <template v-if="canManage" #actions>
      <AppButton @click="addOpen = true">
        <template #icon><FigmaIcon :icon="IconPlus" class="size-4" /></template>
        {{ t('universities.add') }}
      </AppButton>
    </template>
  </PageHeader>

  <DataTable
    :columns="columns"
    :rows="query.data.value?.data ?? []"
    :row-key="rowKey"
    :caption="t('universities.caption')"
    :loading="query.isPending.value"
    :error="query.error.value"
    :meta="query.data.value?.meta ?? null"
    :empty-text="t('universities.empty')"
    clickable
    @row-click="open"
    @page="page = $event"
    @retry="query.refetch()"
  >
    <template #cell-name="{ row }">
      <span class="type-td-strong text-primary">{{ row.name }}</span>
    </template>
    <template #cell-prefix="{ row }">
      <span class="type-mono text-secondary" dir="ltr">{{ row.prefix }}</span>
    </template>
    <template #cell-courses="{ row }">{{ formatNumber(row.counts.courses) }}</template>
    <template #cell-tiers="{ row }">{{ formatNumber(row.counts.tiers) }}</template>
    <template #cell-offices="{ row }">{{ formatNumber(row.counts.offices) }}</template>
    <template #cell-setup="{ row }">
      {{
        t('universities.progress', {
          done: formatNumber(row.journey.progress),
          total: formatNumber(row.journey.total),
        })
      }}
    </template>
    <template #cell-status="{ row }">
      <UniversityStatusPill :status="row.journey.status" />
    </template>
  </DataTable>

  <AddUniversityModal v-if="canManage" v-model:open="addOpen" />
</template>
