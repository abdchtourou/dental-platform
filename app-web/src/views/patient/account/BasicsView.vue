<script setup lang="ts">
/** Edits the name, age, gender and city. Not in the frames, which show them without a way to change them. */
import { reactive, ref } from 'vue'
import { t } from '@/i18n'
import { errorMessage, fieldErrors } from '@/lib/errorMessage'
import { formatNumber } from '@/lib/format'
import { basicsBody, basicsErrors, type Basics } from '@/lib/patientProfile'
import { useFormErrors } from '@/composables/useFormErrors'
import { useProfileUpdate } from '@/composables/useProfileUpdate'
import { useSessionStore } from '@/stores/session'
import ActionBar from '@/components/ui/ActionBar.vue'
import AppButton from '@/components/ui/AppButton.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import TopBar from '@/components/ui/TopBar.vue'
import BasicsFields from '@/components/patient/BasicsFields.vue'

const saved = useSessionStore().patient
const form = reactive<Basics>({
  full_name: saved?.full_name ?? '',
  age: saved ? formatNumber(saved.age) : '',
  gender: saved?.gender,
  city: saved?.city,
})
const { errors, show } = useFormErrors(form)
const formElement = ref<HTMLFormElement | null>(null)
const formError = ref<string | null>(null)
const update = useProfileUpdate(() => basicsBody(form), t('basics.saved'))

async function submit() {
  formError.value = null
  const found = basicsErrors(form)
  await show(found, formElement.value)
  if (Object.keys(found).length) return
  update.mutate(undefined, {
    onError: (e) => {
      const fromServer = fieldErrors(e)
      if (Object.keys(fromServer).some((key) => key in form)) {
        void show(fromServer, formElement.value)
      } else {
        formError.value = errorMessage(e)
      }
    },
  })
}
</script>

<template>
  <TopBar :title="$t('basics.title')" :back="{ name: 'patient-account' }" />
  <form
    ref="formElement"
    class="flex flex-1 flex-col gap-4 md:max-w-[552px] md:flex-none"
    novalidate
    @submit.prevent="submit"
  >
    <NoteBox>{{ $t('basics.note') }}</NoteBox>
    <BasicsFields :model-value="form" :errors="errors" />
    <ActionBar>
      <NoteBox v-if="formError" tone="err" live>{{ formError }}</NoteBox>
      <AppButton type="submit" block :loading="update.isPending.value">
        {{ $t(update.isPending.value ? 'patientFile.saving' : 'basics.save') }}
      </AppButton>
    </ActionBar>
  </form>
</template>
