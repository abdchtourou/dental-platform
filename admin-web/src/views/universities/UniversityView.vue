<script setup lang="ts">
/**
 * University page (Figma frames 04–10, 31; PRD 04-UNI): breadcrumb, name + status, journey card with the
 * next step, 4 tabs with counters. The header action changes with the tab (frames 04–06; none on settings).
 */
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useQuery } from '@tanstack/vue-query'
import {
  catalogKeys,
  getUniversity,
  listUniversityBatches,
  type Course,
  type JourneyStepKey,
} from '@/api/catalog'
import { useSessionStore } from '@/stores/session'
import { isApiError } from '@/api/errors'
import { journeyNext, journeySteps } from '@/lib/journey'
import PageHeader from '@/components/ui/PageHeader.vue'
import AppTabs from '@/components/ui/AppTabs.vue'
import AppButton from '@/components/ui/AppButton.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import LoadingState from '@/components/ui/LoadingState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import JourneyStepper from '@/components/domain/JourneyStepper.vue'
import UniversityStatusPill from '@/components/domain/UniversityStatusPill.vue'
import CoursesTab from './CoursesTab.vue'
import TiersTab from './TiersTab.vue'
import BatchesTab from './BatchesTab.vue'
import SettingsTab from './SettingsTab.vue'
import CourseModal from './CourseModal.vue'
import TierModal from './TierModal.vue'
import AddOfficeModal from './AddOfficeModal.vue'
import IconPlus from '@/assets/figma/plus.svg?component'
import IconCheck from '@/assets/figma/check.svg?component'

type Tab = 'courses' | 'tiers' | 'batches' | 'settings'

const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const session = useSessionStore()
const canManage = computed(() => session.can('catalog.manage'))
const canCreateBatch = computed(() => session.can('batches.create'))

const id = computed(() => Number(route.params.id))
const tab = computed<Tab>({
  get: () => (route.params.tab as Tab) || 'courses',
  set: (value) => void router.replace({ name: 'university', params: { id: id.value, tab: value } }),
})

const universityQuery = useQuery({
  queryKey: computed(() => catalogKeys.university(id.value)),
  queryFn: () => getUniversity(id.value),
})
const batchesQuery = useQuery({
  queryKey: computed(() => catalogKeys.batches(id.value)),
  queryFn: () => listUniversityBatches(id.value),
})

const university = computed(() => universityQuery.data.value)
const steps = computed(() => (university.value ? journeySteps(university.value.journey) : []))
const next = computed(() => (university.value ? journeyNext(university.value.journey) : null))
const notFound = computed(
  () => isApiError(universityQuery.error.value) && universityQuery.error.value.status === 404,
)

const tabs = computed(() => {
  const c = university.value?.counts
  return [
    { value: 'courses', label: t('university.tabs.courses'), count: c?.courses ?? null },
    { value: 'tiers', label: t('university.tabs.tiers'), count: c?.tiers ?? null },
    { value: 'batches', label: t('university.tabs.batches'), count: c?.batches ?? null },
    { value: 'settings', label: t('university.tabs.settings') },
  ]
})

// Modals (opened from the header, the journey bar and the tabs).
const courseModal = ref<{ open: boolean; course: Course | null }>({ open: false, course: null })
const tierOpen = ref(false)
const officeOpen = ref(false)

function openCourse(course: Course | null = null) {
  courseModal.value = { open: true, course }
}

function openTier() {
  if ((university.value?.counts.courses ?? 0) === 0) {
    tab.value = 'courses'
    openCourse()
  } else tierOpen.value = true
}

function needCourse() {
  tab.value = 'courses'
  openCourse()
}

function needTier() {
  tab.value = 'tiers'
  openTier()
}

/** Batch work (wizard, export, delivery) is built in F2 on the batches page. */
function goToBatches(batchId?: number) {
  void router.push(
    batchId
      ? { name: 'batches', params: { id: batchId } }
      : { name: 'batches', query: { new: '1', university_id: String(id.value) } },
  )
}

function runNext(key: JourneyStepKey) {
  const batches = batchesQuery.data.value?.data ?? []
  switch (key) {
    case 'course':
      tab.value = 'courses'
      return openCourse()
    case 'tier':
      tab.value = 'tiers'
      return openTier()
    case 'office':
      tab.value = 'settings'
      officeOpen.value = true
      return
    case 'batch':
      return goToBatches()
    case 'printed':
      return goToBatches(batches.find((b) => b.stage === 'generated')?.id)
    case 'delivered':
      return goToBatches(batches.find((b) => b.stage === 'printed')?.id)
  }
}

/** The next step needs a permission the role may not have; then no button is shown. */
const nextAllowed = computed(() => {
  const key = next.value?.key
  if (!key) return false
  if (key === 'course' || key === 'tier' || key === 'office') return canManage.value
  if (key === 'batch' || key === 'printed') return canCreateBatch.value
  if (key === 'delivered') return session.can('batches.deliver')
  return false
})

const headerAction = computed(() => {
  if (tab.value === 'courses' && canManage.value)
    return { label: t('university.actions.course'), run: () => openCourse() }
  if (tab.value === 'tiers' && canManage.value)
    return { label: t('university.actions.tier'), run: openTier }
  if (tab.value === 'batches' && canCreateBatch.value)
    return { label: t('university.actions.batch'), run: () => goToBatches() }
  return null
})
</script>

<template>
  <LoadingState v-if="universityQuery.isPending.value" />
  <EmptyState v-else-if="notFound" :message="t('university.notFound')">
    <template #action>
      <AppButton variant="secondary" :to="{ name: 'universities' }">{{
        t('university.breadcrumb')
      }}</AppButton>
    </template>
  </EmptyState>
  <ErrorState
    v-else-if="universityQuery.error.value || !university"
    :error="universityQuery.error.value"
    @retry="universityQuery.refetch()"
  />
  <template v-else>
    <PageHeader
      :title="university.name"
      :breadcrumb="[
        { label: t('university.breadcrumb'), to: { name: 'universities' } },
        { label: university.name },
      ]"
    >
      <template #pill><UniversityStatusPill :status="university.journey.status" /></template>
      <template #description>
        {{ t('university.meta', { city: university.city }) }}
        <span class="type-mono" dir="ltr">{{ university.prefix }}</span>
      </template>
      <template v-if="headerAction" #actions>
        <AppButton @click="headerAction.run()">
          <template #icon><FigmaIcon :icon="IconPlus" class="size-4" /></template>
          {{ headerAction.label }}
        </AppButton>
      </template>
    </PageHeader>

    <section class="rounded-xl border border-soft bg-surface p-5 shadow-card">
      <JourneyStepper :title="t('journey.title')" :steps="steps" :next="next">
        <template v-if="next" #action>
          <AppButton v-if="nextAllowed && next.actionLabel" @click="runNext(next.key)">
            {{ next.actionLabel }}
          </AppButton>
          <span v-else />
        </template>
      </JourneyStepper>
      <p
        v-if="!next"
        class="mt-3.5 flex items-center gap-2.5 rounded-md bg-success-surface px-3.5 py-3 type-supporting text-success"
        role="status"
      >
        <FigmaIcon :icon="IconCheck" class="size-[17px]" />
        {{ t('journey.complete', { name: university.name }) }}
      </p>
    </section>

    <AppTabs v-model="tab" :tabs="tabs" :label="t('university.tabs.label')">
      <template #courses>
        <CoursesTab
          :university="university"
          :can-manage="canManage"
          @create="openCourse()"
          @edit="openCourse"
        />
      </template>
      <template #tiers>
        <TiersTab
          :university="university"
          :can-manage="canManage"
          @create="openTier"
          @need-course="needCourse"
        />
      </template>
      <template #batches>
        <BatchesTab
          :university="university"
          :batches="batchesQuery.data.value?.data ?? []"
          :loading="batchesQuery.isPending.value"
          :error="batchesQuery.error.value"
          :can-create="canCreateBatch"
          :can-manage="canManage"
          @retry="batchesQuery.refetch()"
          @create="goToBatches()"
          @open="goToBatches"
          @need-tier="needTier"
        />
      </template>
      <template #settings>
        <SettingsTab
          :university="university"
          :can-manage="canManage"
          @add-office="officeOpen = true"
        />
      </template>
    </AppTabs>

    <template v-if="canManage">
      <CourseModal
        v-model:open="courseModal.open"
        :university="university"
        :course="courseModal.course"
      />
      <TierModal v-model:open="tierOpen" :university="university" />
      <AddOfficeModal v-model:open="officeOpen" :university="university" />
    </template>
  </template>
</template>
