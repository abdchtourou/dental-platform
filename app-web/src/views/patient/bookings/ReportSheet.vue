<script setup lang="ts">
/** Tells the administration about a problem with a booking (frame 17). The API requires the details. */
import { ref, watch } from 'vue'
import { useMutation } from '@tanstack/vue-query'
import { reportBooking, type PatientBooking, type ReportType } from '@/api/patient'
import { useToastStore } from '@/stores/toast'
import { errorMessage } from '@/lib/errorMessage'
import { t } from '@/i18n'
import AppButton from '@/components/ui/AppButton.vue'
import AppSheet from '@/components/ui/AppSheet.vue'
import FormField from '@/components/ui/FormField.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import SelectInput from '@/components/ui/SelectInput.vue'
import TextArea from '@/components/ui/TextArea.vue'

const props = defineProps<{ booking: PatientBooking }>()
const open = defineModel<boolean>('open', { required: true })
const toast = useToastStore()

const types: ReportType[] = [
  'student_unreachable',
  'student_no_show',
  'inappropriate_behavior',
  'other',
]
const options = types.map((value) => ({ value, label: t(`reportSheet.types.${value}`) }))
const type = ref<string>('student_unreachable')
const note = ref('')
const error = ref<string | null>(null)
watch(note, () => (error.value = null))

const report = useMutation({
  mutationFn: () => reportBooking(props.booking.id, type.value as ReportType, note.value.trim()),
  onSuccess: () => {
    toast.success(t('reportSheet.done'))
    open.value = false
  },
})
function submit() {
  error.value = note.value.trim().length < 3 ? t('reportSheet.short') : null
  if (!error.value) report.mutate()
}
</script>

<template>
  <AppSheet v-model:open="open" :title="$t('myBookings.report')">
    <FormField v-slot="{ id }" :label="$t('reportSheet.type')">
      <SelectInput :id="id" v-model="type" :options="options" />
    </FormField>
    <FormField
      v-slot="{ id, describedBy, invalid }"
      :label="$t('reportSheet.details')"
      :error="error"
    >
      <TextArea
        :id="id"
        v-model="note"
        maxlength="1000"
        :aria-describedby="describedBy"
        :invalid="invalid"
      />
    </FormField>
    <NoteBox v-if="report.isError.value" tone="err" live>
      {{ errorMessage(report.error.value) }}
    </NoteBox>
    <AppButton block :loading="report.isPending.value" @click="submit">
      {{ $t(report.isPending.value ? 'reportSheet.sending' : 'reportSheet.send') }}
    </AppButton>
    <AppButton block variant="secondary" @click="open = false">
      {{ $t('booking.rejectSheet.cancel') }}
    </AppButton>
  </AppSheet>
</template>
