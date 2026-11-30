<script setup lang="ts">
/**
 * Reset another admin's MFA (POST /admin/admins/{id}/mfa/reset, docs/mfa.md). A required reason
 * (≥ 5 characters, as the API) and a strong confirmation: the admin's email typed again. The server
 * wipes the TOTP secret and recovery codes and signs the person out everywhere. Not offered on the own
 * row; `cannot_reset_own_mfa` (403) is still explained.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { adminKeys, resetAdminMfa, type AdminRow } from '@/api/admins'
import { useToastStore } from '@/stores/toast'
import { errorMessage, fieldErrors } from '@/lib/errorMessage'
import AppModal from '@/components/ui/AppModal.vue'
import AppButton from '@/components/ui/AppButton.vue'
import FormField from '@/components/ui/FormField.vue'
import TextInput from '@/components/ui/TextInput.vue'
import NoteBox from '@/components/ui/NoteBox.vue'

const props = defineProps<{ admin: AdminRow }>()
const open = defineModel<boolean>('open', { required: true })
const { t } = useI18n()
const queryClient = useQueryClient()
const toast = useToastStore()

const reason = ref('')
const typed = ref('')
const errors = ref<Record<string, string>>({})
const formError = ref<string | null>(null)
watch(open, () => {
  reason.value = ''
  typed.value = ''
  errors.value = {}
  formError.value = null
})

const emailMatches = computed(
  () => typed.value.trim().toLowerCase() === props.admin.email.trim().toLowerCase(),
)

const mutation = useMutation({
  mutationFn: () => resetAdminMfa(props.admin.id, reason.value.trim()),
  onSuccess: async () => {
    toast.success(t('admins.mfa.done', { name: props.admin.full_name }))
    open.value = false
    await queryClient.invalidateQueries({ queryKey: adminKeys.all })
  },
  onError: (e) => {
    errors.value = fieldErrors(e)
    formError.value = Object.keys(errors.value).length ? null : errorMessage(e)
  },
})

function submit() {
  const e: Record<string, string> = {}
  if (reason.value.trim().length < 5) e.reason = t('admins.mfa.reasonShort')
  if (!emailMatches.value) e.confirm = t('admins.mfa.emailMismatch')
  errors.value = e
  formError.value = null
  if (Object.keys(e).length === 0) mutation.mutate()
}
</script>

<template>
  <AppModal
    v-model:open="open"
    :title="t('admins.mfa.title', { name: admin.full_name })"
    :persistent="mutation.isPending.value"
  >
    <form id="mfa-reset-form" class="flex flex-col gap-4" novalidate @submit.prevent="submit">
      <NoteBox tone="warn">{{ t('admins.mfa.body') }}</NoteBox>
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="t('admins.mfa.reason')"
        :error="errors.reason"
      >
        <TextInput
          :id="id"
          v-model="reason"
          :placeholder="t('admins.mfa.reasonPlaceholder')"
          :invalid="invalid"
          :aria-describedby="describedBy"
          maxlength="500"
        />
      </FormField>
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="t('admins.mfa.typeEmail', { email: admin.email })"
        :error="errors.confirm"
      >
        <TextInput
          :id="id"
          v-model="typed"
          ltr
          autocomplete="off"
          :invalid="invalid"
          :aria-describedby="describedBy"
        />
      </FormField>
      <NoteBox v-if="formError" tone="err" live>{{ formError }}</NoteBox>
    </form>
    <template #footer>
      <AppButton variant="secondary" :disabled="mutation.isPending.value" @click="open = false">
        {{ t('common.cancel') }}
      </AppButton>
      <AppButton
        type="submit"
        form="mfa-reset-form"
        variant="danger"
        :disabled="!emailMatches || reason.trim().length < 5"
        :loading="mutation.isPending.value"
      >
        {{ t('admins.mfa.confirm') }}
      </AppButton>
    </template>
  </AppModal>
</template>
