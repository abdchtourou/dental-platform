<script setup lang="ts">
/**
 * Courses tab (Figma frames 04 and 08, PRD 06-UNI): table (course, year, tasks, patient cap total);
 * the selected row shows its tasks in a side card with «تعديل المهام». Empty: frame 08.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useQuery } from '@tanstack/vue-query'
import { catalogKeys, listCourses, type Course, type University } from '@/api/catalog'
import { formatNumber } from '@/lib/format'
import DataTable, { type Column } from '@/components/ui/DataTable.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import AppButton from '@/components/ui/AppButton.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import LoadingState from '@/components/ui/LoadingState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import IconPlus from '@/assets/figma/plus.svg?component'

const props = defineProps<{ university: University; canManage: boolean }>()
const emit = defineEmits<{ create: []; edit: [course: Course] }>()
const { t } = useI18n()

const query = useQuery({
  queryKey: computed(() => catalogKeys.courses(props.university.id)),
  queryFn: () => listCourses(props.university.id),
})
const courses = computed(() => query.data.value ?? [])

const selectedId = ref<number | null>(null)
watch(
  courses,
  (list) => {
    if (!list.some((c) => c.id === selectedId.value)) selectedId.value = list[0]?.id ?? null
  },
  { immediate: true },
)
const selected = computed(() => courses.value.find((c) => c.id === selectedId.value) ?? null)

const columns = computed<Column[]>(() => [
  { key: 'name', label: t('courses.columns.name') },
  { key: 'year', label: t('courses.columns.year') },
  { key: 'tasks', label: t('courses.columns.tasks') },
  { key: 'cap', label: t('courses.columns.cap') },
])

const capTotal = (c: Course) => c.task_definitions.reduce((sum, d) => sum + d.patients_per_task, 0)
const rowKey = (c: Course) => c.id
</script>

<template>
  <LoadingState v-if="query.isPending.value" />
  <ErrorState v-else-if="query.error.value" :error="query.error.value" @retry="query.refetch()" />
  <EmptyState v-else-if="courses.length === 0" :message="t('courses.emptyText')">
    <template v-if="canManage" #action>
      <AppButton @click="emit('create')">
        <template #icon><FigmaIcon :icon="IconPlus" class="size-4" /></template>
        {{ t('courses.emptyAction') }}
      </AppButton>
    </template>
  </EmptyState>
  <div
    v-else
    class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1.7fr)_minmax(0,1fr)]"
  >
    <DataTable
      :columns="columns"
      :rows="courses"
      :row-key="rowKey"
      :caption="t('courses.caption')"
      :selected-key="selectedId"
      clickable
      @row-click="selectedId = $event.id"
    >
      <template #cell-name="{ row }">
        <span class="type-td-strong text-primary">{{ row.name }}</span>
      </template>
      <template #cell-year="{ row }">{{ row.academic_year_label }}</template>
      <template #cell-tasks="{ row }">{{ formatNumber(row.task_definitions.length) }}</template>
      <template #cell-cap="{ row }">{{ formatNumber(capTotal(row)) }}</template>
    </DataTable>

    <aside
      v-if="selected"
      class="flex flex-col gap-3.5 rounded-xl border border-soft bg-surface p-5 shadow-card"
      :aria-label="t('courses.tasksTitle', { name: selected.name })"
    >
      <div class="flex flex-col gap-1">
        <h2 class="type-section-title text-primary">
          {{ t('courses.tasksTitle', { name: selected.name }) }}
        </h2>
        <p class="type-supporting text-muted">{{ t('courses.tasksHint') }}</p>
      </div>
      <ul class="flex flex-col gap-2.5">
        <li
          v-for="task in selected.task_definitions"
          :key="task.id"
          class="flex min-h-12.5 items-center justify-between gap-3 rounded-md bg-mist-2 px-3.5 py-3"
        >
          <span class="type-body text-primary">{{ task.task_name }}</span>
          <span class="shrink-0 type-supporting text-muted">
            {{ t('courses.patients', { count: formatNumber(task.patients_per_task) }) }}
          </span>
        </li>
      </ul>
      <AppButton v-if="canManage" variant="soft" block @click="emit('edit', selected)">
        {{ t('courses.editTasks') }}
      </AppButton>
    </aside>
  </div>
</template>
