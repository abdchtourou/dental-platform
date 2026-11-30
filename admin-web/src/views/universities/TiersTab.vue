<script setup lang="ts">
/**
 * Tiers tab (Figma frames 05 and 09, PRD 08-UNI): name, course count («٣ يختارها الطالب»), price,
 * office commission, validity. No tier can exist before a course (frame 09).
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useQuery } from '@tanstack/vue-query'
import { catalogKeys, listTiers, type CardTier, type University } from '@/api/catalog'
import { formatMoney, formatNumber } from '@/lib/format'
import DataTable, { type Column } from '@/components/ui/DataTable.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import AppButton from '@/components/ui/AppButton.vue'

const props = defineProps<{ university: University; canManage: boolean }>()
const emit = defineEmits<{ create: []; needCourse: [] }>()
const { t } = useI18n()

const hasCourses = computed(() => props.university.counts.courses > 0)
const query = useQuery({
  queryKey: computed(() => catalogKeys.tiers(props.university.id)),
  queryFn: () => listTiers(props.university.id),
  enabled: hasCourses,
})

const columns = computed<Column[]>(() => [
  { key: 'name', label: t('tiers.columns.name') },
  { key: 'course_count', label: t('tiers.columns.courses') },
  { key: 'price', label: t('tiers.columns.price') },
  { key: 'office_commission', label: t('tiers.columns.commission') },
  { key: 'validity_days', label: t('tiers.columns.validity') },
])
const rowKey = (tier: CardTier) => tier.id
</script>

<template>
  <EmptyState v-if="!hasCourses" :message="t('tiers.needCourse')">
    <template v-if="canManage" #action>
      <AppButton @click="emit('needCourse')">{{ t('tiers.needCourseAction') }}</AppButton>
    </template>
  </EmptyState>
  <DataTable
    v-else
    :columns="columns"
    :rows="query.data.value ?? []"
    :row-key="rowKey"
    :caption="t('tiers.caption')"
    :loading="query.isPending.value"
    :error="query.error.value"
    @retry="query.refetch()"
  >
    <template #empty>
      <div class="flex flex-col items-center gap-3">
        <span>{{ t('tiers.emptyText') }}</span>
        <AppButton v-if="canManage" @click="emit('create')">{{ t('tiers.emptyAction') }}</AppButton>
      </div>
    </template>
    <template #cell-name="{ row }">
      <span class="type-td-strong text-primary">{{ row.name }}</span>
    </template>
    <template #cell-course_count="{ row }">
      {{ formatNumber(row.course_count) }}
      <span class="type-meta text-muted">{{ t('tiers.studentPicks') }}</span>
    </template>
    <template #cell-price="{ row }">{{ formatMoney(row.price) }}</template>
    <template #cell-office_commission="{ row }">{{ formatMoney(row.office_commission) }}</template>
    <template #cell-validity_days="{ row }">
      {{ t('tiers.days', { n: formatNumber(row.validity_days) }) }}
    </template>
  </DataTable>
</template>
