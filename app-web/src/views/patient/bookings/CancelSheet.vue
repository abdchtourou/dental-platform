<script setup lang="ts">
/** Why a booking is cancelled (frames 14, 22). The student receives the text. */
import { computed, ref, watch } from 'vue'
import { useMutation } from '@tanstack/vue-query'
import { cancelBooking, type PatientBooking } from '@/api/patient'
import { useRefreshPatientBookings } from '@/composables/usePatientBookings'
import { useToastStore } from '@/stores/toast'
import { errorMessage } from '@/lib/errorMessage'
import { formatNumber } from '@/lib/format'
import { t } from '@/i18n'
import AppButton from '@/components/ui/AppButton.vue'
import AppSheet from '@/components/ui/AppSheet.vue'
import FormField from '@/components/ui/FormField.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import OptionTile from '@/components/ui/OptionTile.vue'
import TextArea from '@/components/ui/TextArea.vue'

const props = defineProps<{ booking: PatientBooking; left: number; limit: number }>()
const open = defineModel<boolean>('open', { required: true })
const toast = useToastStore()
const refresh = useRefreshPatientBookings()

const reasons = ['found', 'time', 'better', 'other'] as const
const reason = ref<string>('found')
const other = ref('')
const error = ref<string | null>(null)
watch([reason, other], () => (error.value = null))
const text = computed(() =>
  reason.value === 'other' ? other.value.trim() : t(`cancelSheet.reasons.${reason.value}`),
)
const description = computed(() =>
  t(props.left <= 1 ? 'cancelSheet.last' : 'cancelSheet.body', {
    name: props.booking.doctor.full_name,
    n: formatNumber(props.left),
    limit: formatNumber(props.limit),
  }),
)

const cancel = useMutation({
  mutationFn: () => cancelBooking(props.booking.id, text.value),
  onSuccess: ({ blocked }) => {
    toast.success(t(blocked ? 'cancelSheet.doneBlocked' : 'cancelSheet.done'))
    open.value = false
  },
  // Also after a refusal: the booking may have been answered or expired meanwhile.
  onSettled: () => void refresh(),
})
function submit() {
  error.value = text.value.length < 3 ? t('booking.rejectSheet.short') : null
  if (!error.value) cancel.mutate()
}
</script>

<template>
  <AppSheet v-model:open="open" :title="$t('cancelSheet.title')" :description="description">
    <fieldset class="flex min-w-0 flex-col gap-2">
      <legend class="sr-only">{{ $t('cancelSheet.title') }}</legend>
      <OptionTile
        v-for="key in reasons"
        :key="key"
        v-model="reason"
        type="radio"
        name="cancel-reason"
        :value="key"
        :label="$t(`cancelSheet.reasons.${key}`)"
      />
    </fieldset>
    <FormField
      v-if="reason === 'other'"
      v-slot="{ id, describedBy, invalid }"
      :label="$t('booking.rejectSheet.other')"
      :error="error"
    >
      <TextArea
        :id="id"
        v-model="other"
        maxlength="500"
        :aria-describedby="describedBy"
        :invalid="invalid"
      />
    </FormField>
    <NoteBox v-if="cancel.isError.value" tone="err" live>
      {{ errorMessage(cancel.error.value) }}
    </NoteBox>
    <AppButton block variant="danger-soft" :loading="cancel.isPending.value" @click="submit">
      {{ $t(cancel.isPending.value ? 'cancelSheet.sending' : 'cancelSheet.confirm') }}
    </AppButton>
    <AppButton block variant="secondary" @click="open = false">
      {{ $t('booking.rejectSheet.cancel') }}
    </AppButton>
  </AppSheet>
</template>
