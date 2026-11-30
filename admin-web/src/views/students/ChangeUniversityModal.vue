<script setup lang="ts">
/**
 * Correct a student's university (Figma frame 47, every role). Step 1: the new university (never the
 * current one) and the warning that the current subscriptions will be put on hold, not deleted.
 * Step 2: a confirmation naming both universities. `same_university` (422) is shown under the field.
 * The result's `held_count` is reported to the profile, which shows it.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { catalogKeys, listUniversities } from '@/api/catalog'
import {
  changeUniversity,
  studentKeys,
  type ChangeUniversityResult,
  type StudentDetail,
} from '@/api/students'
import { useToastStore } from '@/stores/toast'
import { errorMessage, fieldErrors } from '@/lib/errorMessage'
import { formatNumber } from '@/lib/format'
import AppModal from '@/components/ui/AppModal.vue'
import AppButton from '@/components/ui/AppButton.vue'
import FormField from '@/components/ui/FormField.vue'
import SelectInput from '@/components/ui/SelectInput.vue'
import NoteBox from '@/components/ui/NoteBox.vue'

const props = defineProps<{ student: StudentDetail }>()
const emit = defineEmits<{ moved: [result: ChangeUniversityResult] }>()
const open = defineModel<boolean>('open', { required: true })
const { t } = useI18n()
const queryClient = useQueryClient()
const toast = useToastStore()

const step = ref<'form' | 'confirm'>('form')
const universityId = ref<string | undefined>(undefined)
const error = ref<string | null>(null)
const formError = ref<string | null>(null)

watch(open, (isOpen) => {
  if (!isOpen) return
  step.value = 'form'
  universityId.value = undefined
  error.value = null
  formError.value = null
})

const universities = useQuery({
  queryKey: catalogKeys.allUniversities,
  queryFn: () => listUniversities(1, 100),
  enabled: open,
})
const options = computed(() =>
  (universities.data.value?.data ?? [])
    .filter((u) => u.id !== props.student.university?.id)
    .map((u) => ({ value: String(u.id), label: u.name })),
)
const target = computed(() =>
  universities.data.value?.data.find((u) => String(u.id) === universityId.value),
)
const subscriptionCount = computed(() => props.student.subscriptions.length)
const fromName = computed(() => props.student.university?.name ?? '—')

function next() {
  formError.value = null
  if (!universityId.value) {
    error.value = t('students.move.required')
    return
  }
  error.value = null
  step.value = 'confirm'
}

const mutation = useMutation({
  mutationFn: () => changeUniversity(props.student.id, Number(universityId.value)),
  onSuccess: async (result) => {
    toast.success(
      t('students.move.done', {
        name: props.student.full_name,
        university: result.university.name,
      }),
    )
    emit('moved', result)
    open.value = false
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: studentKeys.all }),
      queryClient.invalidateQueries({ queryKey: catalogKeys.allUniversities }),
    ])
  },
  onError: (e) => {
    const fields = fieldErrors(e)
    if (fields.university_id) {
      error.value = fields.university_id
      step.value = 'form'
    } else {
      formError.value = errorMessage(e)
    }
  },
})
</script>

<template>
  <AppModal
    v-model:open="open"
    :title="
      step === 'form'
        ? t('students.move.title', { name: student.full_name })
        : t('students.move.confirmTitle', { name: student.full_name })
    "
    :persistent="mutation.isPending.value"
  >
    <form
      v-if="step === 'form'"
      id="move-form"
      class="flex flex-col gap-4"
      novalidate
      @submit.prevent="next"
    >
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="t('students.move.university')"
        :error="error"
      >
        <SelectInput
          :id="id"
          v-model="universityId"
          :options="options"
          :invalid="invalid"
          :aria-describedby="describedBy"
          @update:model-value="error = null"
        />
      </FormField>
      <NoteBox v-if="subscriptionCount > 0" tone="warn">
        {{ t('students.move.warning', { count: formatNumber(subscriptionCount), from: fromName }) }}
      </NoteBox>
      <NoteBox v-else tone="info">{{ t('students.move.noSubscriptions') }}</NoteBox>
    </form>
    <div v-else class="flex flex-col gap-4">
      <p class="type-body text-secondary">
        {{
          t('students.move.confirmBody', {
            name: student.full_name,
            from: fromName,
            to: target?.name ?? '',
            count: formatNumber(subscriptionCount),
          })
        }}
      </p>
      <NoteBox v-if="subscriptionCount > 0" tone="warn">
        {{ t('students.move.warning', { count: formatNumber(subscriptionCount), from: fromName }) }}
      </NoteBox>
      <NoteBox v-if="formError" tone="err" live>{{ formError }}</NoteBox>
    </div>
    <template #footer>
      <template v-if="step === 'form'">
        <AppButton variant="secondary" @click="open = false">{{ t('common.cancel') }}</AppButton>
        <AppButton type="submit" form="move-form">{{ t('students.move.submit') }}</AppButton>
      </template>
      <template v-else>
        <AppButton variant="secondary" :disabled="mutation.isPending.value" @click="step = 'form'">
          {{ t('students.move.back') }}
        </AppButton>
        <AppButton :loading="mutation.isPending.value" @click="mutation.mutate()">
          {{ t('students.move.confirm') }}
        </AppButton>
      </template>
    </template>
  </AppModal>
</template>
