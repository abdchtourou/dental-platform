<script setup lang="ts">
/** Why a request is refused (frame 35). The patient receives the text. */
import { computed, ref, watch } from 'vue'
import { useMutation } from '@tanstack/vue-query'
import { rejectBooking } from '@/api/student'
import { errorMessage } from '@/lib/errorMessage'
import { t } from '@/i18n'
import AppButton from '@/components/ui/AppButton.vue'
import AppSheet from '@/components/ui/AppSheet.vue'
import FormField from '@/components/ui/FormField.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import SelectInput from '@/components/ui/SelectInput.vue'
import TextArea from '@/components/ui/TextArea.vue'

const props = defineProps<{ bookingId: number }>()
const emit = defineEmits<{ rejected: [] }>()
const open = defineModel<boolean>('open', { required: true })

const reasons = ['time', 'unsuitable', 'medical', 'other'] as const
const options = reasons.map((value) => ({
  value,
  label: t(`booking.rejectSheet.reasons.${value}`),
}))
const reason = ref<string>('time')
const other = ref('')
const error = ref<string | null>(null)
watch([reason, other], () => (error.value = null))
const text = computed(() =>
  reason.value === 'other' ? other.value.trim() : t(`booking.rejectSheet.reasons.${reason.value}`),
)

const reject = useMutation({
  mutationFn: () => rejectBooking(props.bookingId, text.value),
  onSuccess: () => emit('rejected'),
})
function submit() {
  error.value = text.value.length < 3 ? t('booking.rejectSheet.short') : null
  if (!error.value) reject.mutate()
}
</script>

<template>
  <AppSheet v-model:open="open" :title="$t('booking.rejectSheet.title')">
    <FormField v-slot="{ id }" :label="$t('booking.rejectSheet.reason')">
      <SelectInput :id="id" v-model="reason" :options="options" />
    </FormField>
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
    <NoteBox v-if="reject.isError.value" tone="err" live>
      {{ errorMessage(reject.error.value) }}
    </NoteBox>
    <AppButton block variant="danger-soft" :loading="reject.isPending.value" @click="submit">
      {{
        $t(reject.isPending.value ? 'booking.rejectSheet.sending' : 'booking.rejectSheet.confirm')
      }}
    </AppButton>
    <AppButton block variant="secondary" @click="open = false">
      {{ $t('booking.rejectSheet.cancel') }}
    </AppButton>
  </AppSheet>
</template>
