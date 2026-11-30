<script setup lang="ts">
/**
 * New course / edit tasks (Figma frames 13–14, PRD 07-UNI). The name is read-only when editing; the
 * year can change while no student holds the course (the server answers 409 `course_in_use` otherwise,
 * shown in the error note; backend fix #8). Tasks: name + patient cap > 0, at least one row, the last
 * row can't be removed. Years come from GET /admin/academic-years: the active ones, plus the course's
 * own year when it has since been deactivated (it stays shown; the server refuses picking it anew).
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import {
  catalogKeys,
  createCourse,
  updateCourse,
  type Course,
  type University,
} from '@/api/catalog'
import { academicYearKeys, listAcademicYears, yearOptions as toOptions } from '@/api/academicYears'
import { parseWholeNumber } from '@/lib/digits'
import { formatNumber } from '@/lib/format'
import { errorMessage } from '@/lib/errorMessage'
import { useToastStore } from '@/stores/toast'
import { NAV_BADGES_KEY } from '@/composables/useNavBadges'
import AppModal from '@/components/ui/AppModal.vue'
import AppButton from '@/components/ui/AppButton.vue'
import FormField from '@/components/ui/FormField.vue'
import TextInput from '@/components/ui/TextInput.vue'
import SelectInput from '@/components/ui/SelectInput.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import IconPlus from '@/assets/figma/plus.svg?component'
import { Trash2 } from 'lucide-vue-next'

const props = defineProps<{ university: University; course: Course | null }>()
const open = defineModel<boolean>('open', { required: true })
const { t } = useI18n()
const queryClient = useQueryClient()
const toast = useToastStore()

interface Row {
  key: number
  id?: number
  name: string
  cap: string
}

let nextKey = 1
const name = ref('')
const year = ref<string | undefined>(undefined)
const rows = ref<Row[]>([])
const formError = ref<string | null>(null)

const editing = computed(() => props.course !== null)
const title = computed(() =>
  editing.value
    ? t('courses.form.editTitle', { name: props.course!.name })
    : t('courses.form.createTitle', { university: props.university.name }),
)
const years = useQuery({ queryKey: academicYearKeys.all, queryFn: listAcademicYears })
const yearOptions = computed(() =>
  toOptions(years.data.value ?? [], props.course?.academic_year ?? null),
)
/** New course: default to the first active year once the list is there. */
watch(
  [yearOptions, open],
  ([options, isOpen]) => {
    if (isOpen && !props.course && !year.value && options[0]) year.value = options[0].value
  },
  { immediate: true },
)

function newRow(): Row {
  return { key: nextKey++, name: '', cap: '' }
}

watch(open, (v) => {
  if (!v) return
  formError.value = null
  if (props.course) {
    name.value = props.course.name
    year.value = props.course.academic_year
    rows.value = props.course.task_definitions.map((d) => ({
      key: nextKey++,
      id: d.id,
      name: d.task_name,
      cap: formatNumber(d.patients_per_task),
    }))
    if (rows.value.length === 0) rows.value = [newRow()]
  } else {
    name.value = ''
    year.value = yearOptions.value[0]?.value
    rows.value = [newRow()]
  }
})

function removeRow(key: number) {
  if (rows.value.length > 1) rows.value = rows.value.filter((r) => r.key !== key)
}

const mutation = useMutation({
  mutationFn: async () => {
    const tasks = rows.value.map((r) => ({
      ...(r.id ? { id: r.id } : {}),
      task_name: r.name.trim(),
      patients_per_task: parseWholeNumber(r.cap) ?? 0,
    }))
    return props.course
      ? updateCourse(props.course.id, {
          tasks,
          ...(year.value !== props.course.academic_year ? { academic_year: year.value } : {}),
        })
      : createCourse(props.university.id, {
          name: name.value.trim(),
          academic_year: year.value!,
          tasks,
        })
  },
  onSuccess: async () => {
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: catalogKeys.courses(props.university.id) }),
      queryClient.invalidateQueries({ queryKey: ['universities'] }),
      queryClient.invalidateQueries({ queryKey: NAV_BADGES_KEY }),
    ])
    toast.success(editing.value ? t('courses.form.saved') : t('courses.form.created'))
    open.value = false
  },
  onError: (e) => {
    formError.value = errorMessage(e)
  },
})

function submit() {
  formError.value = null
  if (!editing.value && !name.value.trim())
    return void (formError.value = t('courses.form.nameRequired'))
  if (!year.value) return void (formError.value = t('courses.form.yearRequired'))
  if (rows.value.some((r) => !r.name.trim()))
    return void (formError.value = t('courses.form.taskRequired'))
  if (rows.value.some((r) => (parseWholeNumber(r.cap) ?? 0) < 1)) {
    return void (formError.value = t('courses.form.capInvalid'))
  }
  mutation.mutate()
}
</script>

<template>
  <AppModal v-model:open="open" :title="title" :persistent="mutation.isPending.value">
    <form id="course-form" class="flex flex-col gap-4" novalidate @submit.prevent="submit">
      <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_160px]">
        <FormField v-slot="{ id }" :label="t('courses.form.name')">
          <TextInput
            :id="id"
            v-model="name"
            :placeholder="t('courses.form.namePlaceholder')"
            :disabled="editing"
            maxlength="255"
          />
        </FormField>
        <FormField v-slot="{ id }" :label="t('courses.form.year')">
          <SelectInput
            :id="id"
            v-model="year"
            :options="yearOptions"
            :disabled="years.isPending.value"
          />
        </FormField>
      </div>

      <fieldset class="flex flex-col gap-1.5">
        <legend class="mb-1.5 type-label text-secondary">{{ t('courses.form.tasks') }}</legend>
        <div v-for="(row, i) in rows" :key="row.key" class="flex items-center gap-3">
          <TextInput
            v-model="row.name"
            class="flex-1"
            :placeholder="t('courses.form.taskPlaceholder')"
            :aria-label="t('courses.form.taskName', { n: formatNumber(i + 1) })"
            maxlength="255"
          />
          <TextInput
            v-model="row.cap"
            class="w-27.5! shrink-0"
            inputmode="numeric"
            :aria-label="t('courses.form.cap', { n: formatNumber(i + 1) })"
          />
          <button
            type="button"
            class="focus-ring grid size-8 shrink-0 place-items-center rounded-xs hover:bg-mist-2 disabled:cursor-not-allowed disabled:opacity-40"
            :aria-label="t('courses.form.removeTask', { n: formatNumber(i + 1) })"
            :disabled="rows.length === 1"
            @click="removeRow(row.key)"
          >
            <Trash2 :size="20" :stroke-width="1.8" class="text-muted" aria-hidden="true" />
          </button>
        </div>
        <AppButton variant="soft" block size="sm" class="mt-1.5" @click="rows.push(newRow())">
          <template #icon><FigmaIcon :icon="IconPlus" class="size-4" /></template>
          {{ t('courses.form.addTask') }}
        </AppButton>
      </fieldset>

      <NoteBox v-if="formError" tone="err" live>{{ formError }}</NoteBox>
    </form>
    <template #footer>
      <AppButton variant="secondary" :disabled="mutation.isPending.value" @click="open = false">
        {{ t('common.cancel') }}
      </AppButton>
      <AppButton type="submit" form="course-form" :loading="mutation.isPending.value">
        {{ editing ? t('courses.form.save') : t('courses.form.create') }}
      </AppButton>
    </template>
  </AppModal>
</template>
