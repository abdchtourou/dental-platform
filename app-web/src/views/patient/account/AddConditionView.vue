<script setup lang="ts">
/** Adds a condition to the medical file (frame 25): one from the list, or one typed by the patient. */
import { computed, reactive, ref } from 'vue'
import { t } from '@/i18n'
import { errorMessage } from '@/lib/errorMessage'
import { NOTE_MAX, addToNote } from '@/lib/patientProfile'
import { useFormErrors } from '@/composables/useFormErrors'
import { useMedicalConditions } from '@/composables/useMedicalConditions'
import { useProfileUpdate } from '@/composables/useProfileUpdate'
import { useSessionStore } from '@/stores/session'
import ActionBar from '@/components/ui/ActionBar.vue'
import AppButton from '@/components/ui/AppButton.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import FormField from '@/components/ui/FormField.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import SelectInput from '@/components/ui/SelectInput.vue'
import TextArea from '@/components/ui/TextArea.vue'
import TextInput from '@/components/ui/TextInput.vue'
import TopBar from '@/components/ui/TopBar.vue'
import IconDoc from '@/assets/figma/doc.svg?component'

const session = useSessionStore()
const conditions = useMedicalConditions()
const form = reactive({ condition: undefined as string | undefined, other: '', remark: '' })
const { errors, show } = useFormErrors(form)
const formElement = ref<HTMLFormElement | null>(null)

const options = computed(() => {
  const known = new Set(session.patient?.conditions.map((c) => c.id))
  return (conditions.data.value ?? [])
    .filter((c) => !known.has(c.id))
    .map((c) => ({ value: String(c.id), label: c.name }))
})
const placeholder = computed(() => {
  if (conditions.isLoading.value) return t('states.loading')
  return conditions.data.value && !options.value.length ? t('condition.allAdded') : undefined
})
const noteAfter = (note: string | null) =>
  addToNote(note, {
    listed: options.value.find((o) => o.value === form.condition)?.label,
    other: form.other,
    remark: form.remark,
  })

const update = useProfileUpdate(
  (patient) => ({
    condition_ids: [
      ...new Set([
        ...patient.conditions.map((c) => c.id),
        ...(form.condition ? [Number(form.condition)] : []),
      ]),
    ],
    other_conditions_note: noteAfter(patient.other_conditions_note),
  }),
  t('condition.saved'),
)

async function submit() {
  const found: Record<string, string> = {}
  if (!form.condition && !form.other.trim()) found.condition = t('condition.required')
  else if ((noteAfter(session.patient?.other_conditions_note ?? null)?.length ?? 0) > NOTE_MAX) {
    found.remark = t('condition.tooLong')
  }
  await show(found, formElement.value)
  if (!Object.keys(found).length) update.mutate()
}
// «Or another condition»: typing one answers the message under the list too.
function clearRequired() {
  delete errors.value.condition
}
</script>

<template>
  <TopBar :title="$t('condition.title')" :back="{ name: 'patient-account' }" />
  <form
    ref="formElement"
    class="flex flex-1 flex-col gap-4 md:max-w-[552px] md:flex-none"
    novalidate
    @submit.prevent="submit"
  >
    <NoteBox>
      <template #icon><FigmaIcon :icon="IconDoc" class="mt-px size-4.5" /></template>
      {{ $t('condition.note') }}
    </NoteBox>
    <NoteBox v-if="conditions.isError.value" tone="err" live>
      {{ errorMessage(conditions.error.value) }}
      <template #action>
        <AppButton
          variant="secondary"
          size="sm"
          :loading="conditions.isFetching.value"
          @click="conditions.refetch()"
        >
          {{ $t('common.retry') }}
        </AppButton>
      </template>
    </NoteBox>
    <FormField
      v-slot="{ id, describedBy, invalid }"
      :label="$t('condition.listed')"
      :error="errors.condition"
    >
      <SelectInput
        :id="id"
        v-model="form.condition"
        :options="options"
        :placeholder="placeholder"
        :disabled="!options.length"
        :invalid="invalid"
        :aria-describedby="describedBy"
      />
    </FormField>
    <FormField v-slot="{ id }" :label="$t('condition.other')">
      <TextInput
        :id="id"
        v-model="form.other"
        maxlength="200"
        :placeholder="$t('condition.otherPlaceholder')"
        @input="clearRequired"
      />
    </FormField>
    <FormField
      v-slot="{ id, describedBy, invalid }"
      :label="$t('condition.remark')"
      :error="errors.remark"
    >
      <TextArea
        :id="id"
        v-model="form.remark"
        maxlength="700"
        :placeholder="$t('condition.remarkPlaceholder')"
        :invalid="invalid"
        :aria-describedby="describedBy"
      />
    </FormField>
    <ActionBar>
      <NoteBox v-if="update.isError.value" tone="err" live>
        {{ errorMessage(update.error.value) }}
      </NoteBox>
      <AppButton type="submit" block :loading="update.isPending.value">
        {{ $t(update.isPending.value ? 'patientFile.saving' : 'condition.save') }}
      </AppButton>
    </ActionBar>
  </form>
</template>
