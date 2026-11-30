<script setup lang="ts">
/**
 * Students and support (Figma frames 43, 44; PRD 04-SUP). Every role reads. The table (name,
 * university, eligibility) sits beside the selected student's profile (/students/:id).
 *
 * Privacy: the search text (name, university number or PHONE) stays in component state and is never
 * written to the page URL, so it doesn't end up in the browser history, bookmarks or shared links. It
 * survives opening a profile because this view stays mounted for /students and /students/:id. The status
 * and university filters are not personal and live in the URL.
 */
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter, type LocationQueryRaw } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { keepPreviousData, useQuery } from '@tanstack/vue-query'
import { Search } from 'lucide-vue-next'
import {
  listStudents,
  studentKeys,
  type EligibilityStatus,
  type StudentFilters,
  type StudentRow,
} from '@/api/students'
import { catalogKeys, listUniversities } from '@/api/catalog'
import { toLatinDigits } from '@/lib/digits'
import PageHeader from '@/components/ui/PageHeader.vue'
import FilterChips from '@/components/ui/FilterChips.vue'
import DataTable, { type Column } from '@/components/ui/DataTable.vue'
import AppPill, { type PillTone } from '@/components/ui/AppPill.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import SelectInput from '@/components/ui/SelectInput.vue'
import StudentProfile from './StudentProfile.vue'

type Status = 'all' | EligibilityStatus
const STATUSES: Status[] = ['all', 'pending', 'verified', 'rejected']
const ALL = 'all'

const route = useRoute()
const router = useRouter()
const { t } = useI18n()

function str(key: string): string {
  const v = route.query[key]
  return typeof v === 'string' ? v : ''
}
function setQuery(patch: LocationQueryRaw) {
  void router.replace({ query: { ...route.query, ...patch } })
}

const status = computed<Status>({
  get: () => ((STATUSES as string[]).includes(str('status')) ? (str('status') as Status) : 'all'),
  set: (value) => setQuery({ status: value === 'all' ? undefined : value }),
})
const universityId = computed<string>({
  get: () => str('university_id') || ALL,
  set: (value) => setQuery({ university_id: value === ALL ? undefined : value }),
})

// Component state only (never the URL): see the header comment.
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
watch([status, universityId], () => (page.value = 1))

const filters = computed<StudentFilters>(() => {
  const f: StudentFilters = {}
  if (search.value) f.q = search.value
  if (status.value !== 'all') f.status = status.value
  const uni = Number(str('university_id'))
  if (Number.isInteger(uni) && uni > 0) f.university_id = uni
  return f
})

const query = useQuery({
  queryKey: computed(() => studentKeys.list(filters.value, page.value)),
  queryFn: () => listStudents(filters.value, page.value),
  placeholderData: keepPreviousData,
})
const universities = useQuery({
  queryKey: catalogKeys.allUniversities,
  queryFn: () => listUniversities(1, 100),
})
const universityOptions = computed(() => [
  { value: ALL, label: t('students.allUniversities') },
  ...(universities.data.value?.data ?? []).map((u) => ({ value: String(u.id), label: u.name })),
])
const chips = computed(() =>
  STATUSES.map((s) => ({ value: s, label: t(`students.statuses.${s}`) })),
)

const columns = computed<Column[]>(() => [
  { key: 'name', label: t('students.columns.name') },
  { key: 'university', label: t('students.columns.university') },
  { key: 'year', label: t('students.columns.year'), class: 'max-lg:hidden' },
  { key: 'status', label: t('students.columns.status') },
])
const tone: Record<string, PillTone> = { verified: 'succ', pending: 'warn', rejected: 'err' }

const selectedId = computed(() => (route.params.id ? Number(route.params.id) : null))
function openStudent(row: Pick<StudentRow, 'id'>) {
  void router.push({ name: 'students', params: { id: row.id }, query: route.query })
}
const rowKey = (s: StudentRow) => s.id
</script>

<template>
  <PageHeader :title="t('students.title')" :description="t('students.description')" />

  <div class="flex flex-wrap items-end gap-3">
    <FilterChips v-model="status" :options="chips" :label="t('students.filtersLabel')" />
    <div class="ms-auto flex flex-wrap items-end gap-2">
      <div class="w-52">
        <SelectInput
          v-model="universityId"
          :options="universityOptions"
          size="sm"
          :aria-label="t('students.university')"
        />
      </div>
      <label class="relative block w-72">
        <span class="sr-only">{{ t('students.search') }}</span>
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
          :placeholder="t('students.searchPlaceholder')"
          :title="t('students.searchHint')"
          class="focus-ring h-9.5 w-full rounded-md border border-input bg-surface ps-9 pe-3 type-body text-primary"
        />
      </label>
    </div>
  </div>

  <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.6fr)]">
    <DataTable
      :columns="columns"
      :rows="query.data.value?.data ?? []"
      :row-key="rowKey"
      :caption="t('students.caption')"
      :loading="query.isPending.value"
      :error="query.error.value"
      :meta="query.data.value?.meta ?? null"
      :selected-key="selectedId"
      :min-width="380"
      :empty-text="
        !search && status === 'all' && !filters.university_id
          ? t('students.empty')
          : t('students.emptyFilter')
      "
      clickable
      @row-click="openStudent"
      @page="page = $event"
      @retry="query.refetch()"
    >
      <template #cell-name="{ row }">
        <span class="type-td-strong text-primary">{{ row.full_name }}</span>
      </template>
      <template #cell-university="{ row }">{{ row.university?.name ?? '—' }}</template>
      <template #cell-year="{ row }">{{ row.academic_year_label }}</template>
      <template #cell-status="{ row }">
        <AppPill :tone="tone[row.eligibility_status] ?? 'neu'">
          {{ t(`students.statuses.${row.eligibility_status}`) }}
        </AppPill>
      </template>
    </DataTable>

    <StudentProfile v-if="selectedId !== null" :id="selectedId" :key="selectedId" />
    <EmptyState v-else>{{ t('students.pickOne') }}</EmptyState>
  </div>
</template>
