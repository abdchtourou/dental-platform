<script setup lang="ts">
/**
 * Add or edit an academic year (no frame, design question #121).
 * - Add: code (validated like the API: lowercase letters, digits, `_`, ≤ 20; immutable afterwards),
 *   Arabic name, optional order (blank → the server puts it last).
 * - Edit: name, order, active. The code is shown read-only. PATCH sends only what changed.
 * Deactivating goes through a confirmation step that says what it does: new registrations and new
 * courses stop using the year, existing students and courses are unaffected, it can be reactivated.
 * 422 / 409 field errors show under their field; anything else in the note.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import {
  YEAR_CODE_MAX,
  YEAR_CODE_PATTERN,
  academicYearKeys,
  createAcademicYear,
  updateAcademicYear,
  yearPatch,
  type AcademicYear,
} from '@/api/academicYears'
import { parseWholeNumber } from '@/lib/digits'
import { formatNumber } from '@/lib/format'
import { errorMessage, fieldErrors } from '@/lib/errorMessage'
import { useToastStore } from '@/stores/toast'
import AppModal from '@/components/ui/AppModal.vue'
import AppButton from '@/components/ui/AppButton.vue'
import FormField from '@/components/ui/FormField.vue'
import TextInput from '@/components/ui/TextInput.vue'
import CheckboxCard from '@/components/ui/CheckboxCard.vue'
import NoteBox from '@/components/ui/NoteBox.vue'

const props = defineProps<{ year: AcademicYear | null }>()
const open = defineModel<boolean>('open', { required: true })
const { t } = useI18n()
const queryClient = useQueryClient()
const toast = useToastStore()

const step = ref<'form' | 'confirm'>('form')
const code = ref('')
const name = ref('')
const order = ref('')
const active = ref(true)
const errors = ref<Record<string, string>>({})
const formError = ref<string | null>(null)

const editing = computed(() => props.year !== null)

watch(open, (v) => {
  if (!v) return
  step.value = 'form'
  errors.value = {}
  formError.value = null
  code.value = props.year?.code ?? ''
  name.value = props.year?.name_ar ?? ''
  order.value = props.year ? formatNumber(props.year.sort_order) : ''
  active.value = props.year?.is_active ?? true
})

const patch = computed(() =>
  props.year
    ? yearPatch(props.year, {
        name_ar: name.value,
        sort_order: parseWholeNumber(order.value) ?? props.year.sort_order,
        is_active: active.value,
      })
    : {},
)
const deactivating = computed(() => patch.value.is_active === false)

const mutation = useMutation({
  mutationFn: () => {
    if (props.year) return updateAcademicYear(props.year.id, patch.value)
    const sortOrder = parseWholeNumber(order.value)
    return createAcademicYear({
      code: code.value.trim(),
      name_ar: name.value.trim(),
      ...(sortOrder !== null ? { sort_order: sortOrder } : {}),
    })
  },
  onSuccess: async () => {
    toast.success(editing.value ? t('academicYears.form.saved') : t('academicYears.form.created'))
    open.value = false
    // Courses and students show the year's name: refresh what may display it.
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: academicYearKeys.all }),
      queryClient.invalidateQueries({ queryKey: ['universities'] }),
      queryClient.invalidateQueries({ queryKey: ['students'] }),
    ])
  },
  onError: (e) => {
    const fields = fieldErrors(e)
    if (Object.keys(fields).length) {
      errors.value = fields
      step.value = 'form'
    } else {
      formError.value = errorMessage(e)
    }
  },
})

function validate(): Record<string, string> {
  const out: Record<string, string> = {}
  if (!editing.value) {
    const c = code.value.trim()
    if (!c) out.code = t('academicYears.form.codeRequired')
    else if (c.length > YEAR_CODE_MAX) out.code = t('academicYears.form.codeTooLong')
    else if (!YEAR_CODE_PATTERN.test(c)) out.code = t('academicYears.form.codeFormat')
  }
  if (!name.value.trim()) out.name_ar = t('academicYears.form.nameRequired')
  const o = order.value.trim()
  if ((o || editing.value) && parseWholeNumber(o) === null) {
    out.sort_order = t('academicYears.form.orderInvalid')
  }
  return out
}

function submit() {
  formError.value = null
  errors.value = validate()
  if (Object.keys(errors.value).length) return
  if (editing.value && Object.keys(patch.value).length === 0) {
    formError.value = t('academicYears.form.noChanges')
    return
  }
  if (deactivating.value) step.value = 'confirm'
  else mutation.mutate()
}
</script>

<template>
  <AppModal
    v-model:open="open"
    :title="
      step === 'confirm' && year
        ? t('academicYears.confirm.title', { name: year.name_ar })
        : year
          ? t('academicYears.form.editTitle', { name: year.name_ar })
          : t('academicYears.form.createTitle')
    "
    :persistent="mutation.isPending.value"
  >
    <form
      v-if="step === 'form'"
      id="academic-year-form"
      class="flex flex-col gap-4"
      novalidate
      @submit.prevent="submit"
    >
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="t('academicYears.form.code')"
        :hint="editing ? t('academicYears.form.codeFixed') : t('academicYears.form.codeHint')"
        :error="errors.code"
      >
        <TextInput
          :id="id"
          v-model="code"
          dir="ltr"
          class="type-mono"
          autocomplete="off"
          spellcheck="false"
          :disabled="editing"
          :invalid="invalid"
          :aria-describedby="describedBy"
          :maxlength="YEAR_CODE_MAX"
          placeholder="3rd"
        />
      </FormField>
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="t('academicYears.form.name')"
        :error="errors.name_ar"
      >
        <TextInput
          :id="id"
          v-model="name"
          :placeholder="t('academicYears.form.namePlaceholder')"
          :invalid="invalid"
          :aria-describedby="describedBy"
          maxlength="100"
        />
      </FormField>
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="t('academicYears.form.order')"
        :hint="editing ? undefined : t('academicYears.form.orderHint')"
        :optional="!editing"
        :error="errors.sort_order"
      >
        <TextInput
          :id="id"
          v-model="order"
          inputmode="numeric"
          class="max-w-40"
          :invalid="invalid"
          :aria-describedby="describedBy"
        />
      </FormField>
      <CheckboxCard
        v-if="editing"
        v-model="active"
        :title="t('academicYears.form.active')"
        :description="t('academicYears.form.activeHint')"
      />
      <NoteBox v-if="formError" tone="err" live>{{ formError }}</NoteBox>
    </form>

    <div v-else class="flex flex-col gap-3">
      <NoteBox tone="warn">{{ t('academicYears.confirm.body') }}</NoteBox>
      <p v-if="year" class="type-body text-secondary">
        {{
          t('academicYears.confirm.usage', {
            courses: formatNumber(year.courses_count),
            students: formatNumber(year.students_count),
          })
        }}
      </p>
      <NoteBox v-if="formError" tone="err" live>{{ formError }}</NoteBox>
    </div>

    <template #footer>
      <template v-if="step === 'form'">
        <AppButton variant="secondary" :disabled="mutation.isPending.value" @click="open = false">
          {{ t('common.cancel') }}
        </AppButton>
        <AppButton type="submit" form="academic-year-form" :loading="mutation.isPending.value">
          {{ editing ? t('academicYears.form.save') : t('academicYears.form.create') }}
        </AppButton>
      </template>
      <template v-else>
        <AppButton variant="secondary" :disabled="mutation.isPending.value" @click="step = 'form'">
          {{ t('academicYears.confirm.back') }}
        </AppButton>
        <AppButton variant="danger" :loading="mutation.isPending.value" @click="mutation.mutate()">
          {{ t('academicYears.confirm.confirm') }}
        </AppButton>
      </template>
    </template>
  </AppModal>
</template>
