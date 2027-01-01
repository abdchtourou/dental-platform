<script setup lang="ts">
/**
 * The medical file (frame 03): required once, right after the account is made. The name, age, gender and
 * city come from the sign-up. The consent always starts empty; the API has no place to keep its date.
 */
import { computed, reactive, ref } from 'vue'
import { onBeforeRouteLeave, useRouter } from 'vue-router'
import { useMutation } from '@tanstack/vue-query'
import { updateProfile } from '@/api/patient'
import { useFormErrors } from '@/composables/useFormErrors'
import { useLogout } from '@/composables/useLogout'
import { useMedicalConditions } from '@/composables/useMedicalConditions'
import { useSessionStore } from '@/stores/session'
import { errorMessage, fieldErrors } from '@/lib/errorMessage'
import { formatNumber } from '@/lib/format'
import { NOTE_MAX, basicsBody, basicsErrors, profileWith } from '@/lib/patientProfile'
import { t } from '@/i18n'
import ActionBar from '@/components/ui/ActionBar.vue'
import AppButton from '@/components/ui/AppButton.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import FormField from '@/components/ui/FormField.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import OptionTile from '@/components/ui/OptionTile.vue'
import TextInput from '@/components/ui/TextInput.vue'
import TopBar from '@/components/ui/TopBar.vue'
import BasicsFields from '@/components/patient/BasicsFields.vue'
import IconWarn from '@/assets/figma/note-warn.svg?component'
import { keepDraft, takeDraft, type MedicalFileForm } from './medicalFileDraft'

const router = useRouter()
const session = useSessionStore()
const { loggingOut, logout } = useLogout()
const conditions = useMedicalConditions()

const saved = session.patient
const form = reactive<MedicalFileForm>(
  takeDraft(saved?.id) ?? {
    full_name: saved?.full_name ?? '',
    age: saved?.age ? formatNumber(saved.age) : '',
    gender: saved?.gender,
    city: saved?.city,
    condition_ids: saved?.conditions.map((c) => c.id) ?? [],
    other: saved?.other_conditions_note ?? '',
    consent: false,
  },
)
onBeforeRouteLeave((to) => {
  if (to.name === 'patient-privacy' && saved) keepDraft(saved.id, form)
})

const { errors, show } = useFormErrors(form)
const formElement = ref<HTMLFormElement | null>(null)
const formError = ref<string | null>(null)

const save = useMutation({
  mutationFn: () =>
    updateProfile(
      profileWith(session.patient!, {
        ...basicsBody(form),
        condition_ids: form.condition_ids,
        other_conditions_note: form.other.trim() || null,
      }),
    ),
  onSuccess: async (profile) => {
    session.patient = profile
    await router.replace({ name: 'patient-doctors' })
  },
  onError: async (e) => {
    const { other_conditions_note: other, ...found } = fieldErrors(e)
    if (other) found.other = other
    if (Object.keys(found).some((key) => key in form)) await show(found, formElement.value)
    else formError.value = errorMessage(e)
  },
})

async function submit() {
  formError.value = null
  const found = basicsErrors(form)
  if (!form.consent) found.consent = t('patientFile.errors.consent')
  await show(found, formElement.value)
  if (!Object.keys(found).length) save.mutate()
}
// Without the list the file would say «no conditions», which may be false.
const ready = computed(() => conditions.data.value !== undefined)
</script>

<template>
  <TopBar :title="$t('patientFile.title')" />
  <form
    ref="formElement"
    class="flex flex-1 flex-col gap-4 md:flex-none md:gap-6"
    novalidate
    @submit.prevent="submit"
  >
    <NoteBox tone="warn">
      <strong class="font-bold">{{ $t('patientFile.required') }}</strong>
      {{ $t('patientFile.why') }}
    </NoteBox>
    <div class="grid items-start gap-4 md:grid-cols-2 md:gap-6">
      <div class="flex min-w-0 flex-col gap-4">
        <BasicsFields :model-value="form" :errors="errors" />
      </div>
      <div class="flex min-w-0 flex-col gap-4">
        <fieldset class="min-w-0">
          <legend class="mb-1.5 type-label text-secondary">
            {{ $t('patientFile.conditions') }}
          </legend>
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
          <div v-else-if="!ready" role="status" data-loading class="grid grid-cols-2 gap-2">
            <span class="sr-only">{{ $t('states.loading') }}</span>
            <span v-for="i in 4" :key="i" class="h-12 animate-pulse rounded-xl bg-mist" />
          </div>
          <div v-else class="grid grid-cols-2 gap-2">
            <OptionTile
              v-for="condition in conditions.data.value"
              :key="condition.id"
              v-model="form.condition_ids"
              :value="condition.id"
              :label="condition.name"
            />
          </div>
        </fieldset>
        <FormField
          v-slot="{ id, describedBy, invalid }"
          :label="$t('patientFile.other')"
          :error="errors.other"
        >
          <TextInput
            :id="id"
            v-model="form.other"
            :maxlength="NOTE_MAX"
            :placeholder="$t('patientFile.otherPlaceholder')"
            :invalid="invalid"
            :aria-describedby="describedBy"
          />
        </FormField>
        <button
          type="button"
          class="focus-ring self-start rounded-xs type-label-strong text-brand-text hover:underline"
          :disabled="loggingOut"
          @click="logout"
        >
          {{ $t(loggingOut ? 'account.loggingOut' : 'account.logout') }}
        </button>
      </div>
    </div>
    <ActionBar>
      <div>
        <label class="flex cursor-pointer items-start gap-3 type-body text-primary">
          <input
            v-model="form.consent"
            type="checkbox"
            class="focus-ring mt-px size-5 shrink-0 accent-brand"
            :class="errors.consent ? 'rounded-xs outline-2 outline-error' : ''"
            :aria-invalid="!!errors.consent || undefined"
            :aria-describedby="errors.consent ? 'consent-error' : undefined"
          />
          <span>{{ $t('patientFile.consent') }}</span>
        </label>
        <RouterLink
          :to="{ name: 'patient-privacy' }"
          class="focus-ring ms-8 rounded-xs type-label-strong text-brand-text hover:underline"
        >
          {{ $t('patientFile.readPolicy') }}
        </RouterLink>
        <p
          v-if="errors.consent"
          id="consent-error"
          class="ms-8 mt-1 flex items-start gap-1.5 type-meta text-error"
          role="alert"
        >
          <FigmaIcon :icon="IconWarn" class="mt-0.5 size-3.5" />
          <span class="min-w-0">{{ errors.consent }}</span>
        </p>
      </div>
      <NoteBox v-if="formError" tone="err" live>{{ formError }}</NoteBox>
      <AppButton type="submit" block :loading="save.isPending.value" :disabled="!ready">
        {{ $t(save.isPending.value ? 'patientFile.saving' : 'patientFile.save') }}
      </AppButton>
    </ActionBar>
  </form>
</template>
