<script setup lang="ts">
/**
 * Manual credit (Figma frames 45, 46; PRD 04-SUP): course (only the active courses of the student's
 * university, from its courses endpoint), a reason from the API's fixed list and a required ticket
 * reference. The support cap is shown («١ من ٢»); the profile disables the button when the caller can't
 * grant any more, and a 403 `manual_credit_cap_reached` is still explained. `course_already_held` (409)
 * and the 422 course errors go under the course. An unverified student gets a non-blocking warning.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { catalogKeys, listCourses } from '@/api/catalog'
import {
  MANUAL_CREDIT_REASONS,
  grantManualCredit,
  studentKeys,
  type ManualCreditReason,
  type StudentDetail,
} from '@/api/students'
import { isApiError } from '@/api/errors'
import { useToastStore } from '@/stores/toast'
import { errorMessage, fieldErrors } from '@/lib/errorMessage'
import { formatNumber } from '@/lib/format'
import AppModal from '@/components/ui/AppModal.vue'
import AppButton from '@/components/ui/AppButton.vue'
import FormField from '@/components/ui/FormField.vue'
import SelectInput from '@/components/ui/SelectInput.vue'
import TextInput from '@/components/ui/TextInput.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import LoadingState from '@/components/ui/LoadingState.vue'

const props = defineProps<{ student: StudentDetail }>()
const open = defineModel<boolean>('open', { required: true })
const { t } = useI18n()
const queryClient = useQueryClient()
const toast = useToastStore()

const courseId = ref<string | undefined>(undefined)
const reason = ref<string | undefined>(undefined)
const ticket = ref('')
const errors = ref<Record<string, string>>({})
const formError = ref<string | null>(null)

watch(open, (isOpen) => {
  if (!isOpen) return
  courseId.value = undefined
  reason.value = undefined
  ticket.value = ''
  errors.value = {}
  formError.value = null
})

const universityId = computed(() => props.student.university?.id ?? 0)
const courses = useQuery({
  queryKey: computed(() => catalogKeys.courses(universityId.value)),
  queryFn: () => listCourses(universityId.value),
  enabled: computed(() => open.value && universityId.value > 0),
})
/** Courses with a valid subscription can't be granted again (the server answers 409). */
const heldCourseIds = computed(
  () =>
    new Set(
      props.student.subscriptions.filter((s) => !s.expired && s.course).map((s) => s.course!.id),
    ),
)
const courseOptions = computed(() =>
  (courses.data.value ?? [])
    .filter((c) => c.is_active)
    .map((c) => ({
      value: String(c.id),
      label: heldCourseIds.value.has(c.id)
        ? t('students.credit.courseHeld', { course: c.name })
        : c.name,
      disabled: heldCourseIds.value.has(c.id),
    })),
)
/** Labels come from the API next to their keys (backend fix #22); the local ones are a fallback. */
const reasonOptions = computed(() =>
  MANUAL_CREDIT_REASONS.map((r) => ({
    value: r,
    label:
      props.student.manual_credits.reasons.find((x) => x.key === r)?.label ??
      t(`students.reasons.${r}`),
  })),
)
const cap = computed(() => props.student.manual_credits.your_cap)

const mutation = useMutation({
  mutationFn: () =>
    grantManualCredit(props.student.id, {
      course_id: Number(courseId.value),
      reason: reason.value as ManualCreditReason,
      ticket_ref: ticket.value.trim(),
    }),
  onSuccess: async (result) => {
    toast.success(
      t('students.credit.done', {
        name: props.student.full_name,
        course: result.subscription.course?.name ?? '',
      }),
    )
    open.value = false
    await queryClient.invalidateQueries({ queryKey: studentKeys.detail(props.student.id) })
  },
  onError: (e) => {
    const fields = fieldErrors(e)
    if (isApiError(e) && (e.isConflict || e.isValidation) && e.field === 'course_id') {
      fields.course_id = errorMessage(e)
    }
    errors.value = fields
    formError.value = Object.keys(fields).length ? null : errorMessage(e)
    if (
      isApiError(e) &&
      (e.code === 'manual_credit_cap_reached' || e.code === 'course_already_held')
    ) {
      // The profile (cap, subscriptions) changed elsewhere: refresh it behind the modal. Not awaited:
      // an awaited onError keeps the mutation pending, which would block closing the modal meanwhile.
      void queryClient.invalidateQueries({ queryKey: studentKeys.detail(props.student.id) })
    }
  },
})

function submit() {
  const e: Record<string, string> = {}
  if (!courseId.value) e.course_id = t('students.credit.courseRequired')
  if (!reason.value) e.reason = t('students.credit.reasonRequired')
  if (!ticket.value.trim()) e.ticket_ref = t('students.credit.ticketRequired')
  errors.value = e
  formError.value = null
  if (Object.keys(e).length === 0) mutation.mutate()
}
</script>

<template>
  <AppModal
    v-model:open="open"
    :title="t('students.credit.title', { name: student.full_name })"
    :persistent="mutation.isPending.value"
  >
    <form id="credit-form" class="flex flex-col gap-4" novalidate @submit.prevent="submit">
      <NoteBox v-if="!student.student_verified" tone="warn">
        {{ t('students.credit.unverified') }}
      </NoteBox>
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="t('students.credit.course')"
        :error="errors.course_id"
      >
        <LoadingState v-if="courses.isPending.value" bare />
        <p v-else-if="courseOptions.length === 0" class="type-supporting text-muted">
          {{ t('students.credit.noCourses') }}
        </p>
        <SelectInput
          v-else
          :id="id"
          v-model="courseId"
          :options="courseOptions"
          :placeholder="t('students.credit.coursePlaceholder')"
          :invalid="invalid"
          :aria-describedby="describedBy"
          @update:model-value="errors.course_id = ''"
        />
      </FormField>
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="t('students.credit.reason')"
        :error="errors.reason"
      >
        <SelectInput
          :id="id"
          v-model="reason"
          :options="reasonOptions"
          :placeholder="t('students.credit.reasonPlaceholder')"
          :invalid="invalid"
          :aria-describedby="describedBy"
          @update:model-value="errors.reason = ''"
        />
      </FormField>
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="t('students.credit.ticket')"
        :error="errors.ticket_ref"
      >
        <TextInput
          :id="id"
          v-model="ticket"
          ltr
          mono
          :placeholder="t('students.credit.ticketPlaceholder')"
          :invalid="invalid"
          :aria-describedby="describedBy"
          maxlength="100"
          autocomplete="off"
        />
      </FormField>
      <p v-if="cap !== null" class="type-meta text-muted" data-testid="credit-cap">
        {{ t('students.credit.capHint', { cap: formatNumber(cap) }) }}
        {{
          t('students.credit.capCount', {
            count: formatNumber(student.manual_credits.count),
            cap: formatNumber(cap),
          })
        }}
      </p>
      <NoteBox v-if="formError" tone="err" live>{{ formError }}</NoteBox>
    </form>
    <template #footer>
      <AppButton variant="secondary" :disabled="mutation.isPending.value" @click="open = false">
        {{ t('common.cancel') }}
      </AppButton>
      <AppButton type="submit" form="credit-form" :loading="mutation.isPending.value">
        {{ t('students.credit.submit') }}
      </AppButton>
    </template>
  </AppModal>
</template>
