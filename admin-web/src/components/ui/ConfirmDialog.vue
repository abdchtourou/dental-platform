<script setup lang="ts">
/**
 * Confirmation for dangerous actions (disable a batch, change a university, deactivate an admin …).
 * Optional reason field: required when the API requires one (the confirm button stays disabled until it
 * is filled), or optional with `reasonOptional` (e.g. card visibility).
 */
import { computed, ref, watch } from 'vue'
import AppModal from './AppModal.vue'
import AppButton from './AppButton.vue'
import NoteBox from './NoteBox.vue'
import FormField from './FormField.vue'
import TextInput from './TextInput.vue'
import { errorMessage } from '@/lib/errorMessage'

const props = withDefaults(
  defineProps<{
    title: string
    confirmLabel: string
    tone?: 'danger' | 'primary'
    reasonLabel?: string
    reasonOptional?: boolean
    /** Minimum length of a required reason (the API's rule). */
    reasonMinLength?: number
    busy?: boolean
    error?: unknown
  }>(),
  { tone: 'danger', busy: false, reasonOptional: false, reasonMinLength: 1 },
)
const emit = defineEmits<{ confirm: [reason: string] }>()
const open = defineModel<boolean>('open', { required: true })

const reason = ref('')
watch(open, (v) => {
  if (v) reason.value = ''
})
const canConfirm = computed(
  () =>
    !props.reasonLabel ||
    props.reasonOptional ||
    reason.value.trim().length >= props.reasonMinLength,
)
</script>

<template>
  <AppModal v-model:open="open" :title="title" :persistent="busy">
    <div class="type-body text-secondary"><slot /></div>
    <FormField
      v-if="reasonLabel"
      v-slot="{ id, describedBy }"
      :label="reasonLabel"
      :optional="reasonOptional"
    >
      <TextInput
        :id="id"
        v-model="reason"
        :aria-describedby="describedBy"
        :required="!reasonOptional"
        :minlength="reasonOptional ? undefined : reasonMinLength"
        maxlength="255"
      />
    </FormField>
    <NoteBox v-if="error" tone="err" live>{{ errorMessage(error) }}</NoteBox>
    <template #footer>
      <AppButton variant="secondary" :disabled="busy" @click="open = false">{{
        $t('common.cancel')
      }}</AppButton>
      <AppButton
        :variant="tone === 'danger' ? 'danger' : 'primary'"
        :disabled="!canConfirm"
        :loading="busy"
        @click="emit('confirm', reason.trim())"
      >
        {{ confirmLabel }}
      </AppButton>
    </template>
  </AppModal>
</template>
