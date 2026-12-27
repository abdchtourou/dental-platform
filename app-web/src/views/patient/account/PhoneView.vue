<script setup lang="ts">
/** Changes the phone number (frame 26). The design confirms it by SMS; the API can't send any. */
import { reactive, ref } from 'vue'
import { t } from '@/i18n'
import { toLatinDigits } from '@/lib/digits'
import { errorMessage, fieldErrors } from '@/lib/errorMessage'
import { phoneError } from '@/lib/patientProfile'
import { useFormErrors } from '@/composables/useFormErrors'
import { useProfileUpdate } from '@/composables/useProfileUpdate'
import { useSessionStore } from '@/stores/session'
import ActionBar from '@/components/ui/ActionBar.vue'
import AppButton from '@/components/ui/AppButton.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import TopBar from '@/components/ui/TopBar.vue'
import PhoneField from '@/components/patient/PhoneField.vue'

const session = useSessionStore()
const form = reactive({ phone: session.patient?.phone ?? '' })
const { errors, show } = useFormErrors(form)
const formElement = ref<HTMLFormElement | null>(null)
const update = useProfileUpdate(
  () => ({ phone: toLatinDigits(form.phone.trim()) }),
  t('phone.saved'),
)

async function submit() {
  const problem = phoneError(form.phone)
  await show(problem ? { phone: problem } : {}, formElement.value)
  if (problem) return
  update.mutate(undefined, {
    onError: (e) => void show(fieldErrors(e), formElement.value),
  })
}
</script>

<template>
  <TopBar :title="$t('phone.title')" :back="{ name: 'patient-account' }" />
  <form
    ref="formElement"
    class="flex flex-1 flex-col gap-4 md:max-w-[552px] md:flex-none"
    novalidate
    @submit.prevent="submit"
  >
    <NoteBox>{{ $t('phone.note') }}</NoteBox>
    <PhoneField v-model="form.phone" :error="errors.phone" />
    <ActionBar>
      <NoteBox v-if="update.isError.value && !errors.phone" tone="err" live>
        {{ errorMessage(update.error.value) }}
      </NoteBox>
      <AppButton type="submit" block :loading="update.isPending.value">
        {{ $t(update.isPending.value ? 'patientFile.saving' : 'phone.save') }}
      </AppButton>
    </ActionBar>
  </form>
</template>
