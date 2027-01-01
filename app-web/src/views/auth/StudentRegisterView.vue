<script setup lang="ts">
/**
 * Student sign-up (frames 02, 03). Two calls: the account, then its document. If only the second fails
 * the account exists, so the student goes on to the documents page to send it again.
 * Not in the frames but needed by the API: the password and the kind of document.
 */
import type { HeardFrom } from '@/lib/heardFrom'
import { computed, reactive, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useQuery } from '@tanstack/vue-query'
import { useSessionStore } from '@/stores/session'
import { useToastStore } from '@/stores/toast'
import {
  fetchAcademicYears,
  fetchUniversities,
  uploadDocument,
  type DocumentType,
} from '@/api/student'
import { isApiError } from '@/api/errors'
import { t } from '@/i18n'
import { toLatinDigits } from '@/lib/digits'
import { documentError } from '@/lib/documentFile'
import { errorMessage, fieldErrors, formatWait } from '@/lib/errorMessage'
import { phoneError } from '@/lib/patientProfile'
import { useCountdown } from '@/composables/useCountdown'
import { useFormErrors } from '@/composables/useFormErrors'
import BrandLogo from '@/components/layout/BrandLogo.vue'
import FormField from '@/components/ui/FormField.vue'
import TextInput from '@/components/ui/TextInput.vue'
import SelectInput from '@/components/ui/SelectInput.vue'
import HeardFromField from '@/components/auth/HeardFromField.vue'
import AppButton from '@/components/ui/AppButton.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import DocumentFields from '@/components/student/DocumentFields.vue'
import IconBack from '@/assets/figma/arrow-right.svg?component'

const MIN_PASSWORD = 8

const router = useRouter()
const session = useSessionStore()
const toast = useToastStore()

const years = useQuery({ queryKey: ['academic-years'], queryFn: fetchAcademicYears })
const universities = useQuery({ queryKey: ['universities'], queryFn: fetchUniversities })
const yearOptions = computed(() =>
  (years.data.value ?? []).map((y) => ({ value: y.code, label: y.name_ar })),
)
const universityOptions = computed(() =>
  (universities.data.value ?? []).map((u) => ({ value: String(u.id), label: u.name })),
)
const listsFailed = computed(() => years.isError.value || universities.isError.value)
const listsRetrying = computed(() => years.isFetching.value || universities.isFetching.value)
function retryLists() {
  if (years.isError.value) void years.refetch()
  if (universities.isError.value) void universities.refetch()
}

const form = reactive({
  full_name: '',
  university_number: '',
  academic_year: undefined as string | undefined,
  university_id: undefined as string | undefined,
  phone: '',
  email: '',
  password: '',
})
const heardFrom = ref<HeardFrom>()
const documentType = ref<DocumentType>('university_card')
const file = ref<File | null>(null)

const busy = ref(false)
const { errors, show } = useFormErrors(form)
watch(file, () => delete errors.value.document)
const formError = ref<string | null>(null)
const lockout = useCountdown()
const formElement = ref<HTMLFormElement | null>(null)

function validate(): Record<string, string> {
  const out: Record<string, string> = {}
  for (const key of Object.keys(form) as (keyof typeof form)[]) {
    if (!form[key]?.trim()) out[key] = t(`register.required.${key}`)
  }
  if (!out.phone) {
    const incomplete = phoneError(form.phone)
    if (incomplete) out.phone = incomplete
  }
  if (!out.email && !/^\S+@\S+\.\S+$/.test(form.email.trim())) {
    out.email = t('register.invalidEmail')
  }
  if (!out.password && form.password.length < MIN_PASSWORD) {
    out.password = t('register.shortPassword')
  }
  const problem = documentError(file.value)
  if (problem) out.document = problem
  return out
}

const showErrors = (found: Record<string, string>) => show(found, formElement.value)

async function submit() {
  formError.value = null
  const found = validate()
  await showErrors(found)
  if (Object.keys(found).length) return

  busy.value = true
  try {
    await session.register({
      full_name: form.full_name.trim(),
      university_number: toLatinDigits(form.university_number.trim()),
      university_id: Number(form.university_id),
      academic_year: form.academic_year!,
      phone: toLatinDigits(form.phone.trim()),
      email: form.email.trim(),
      password: form.password,
      heard_from: heardFrom.value,
    })
  } catch (e) {
    busy.value = false
    if (isApiError(e) && e.isRateLimited && e.retryAfter) lockout.start(e.retryAfter)
    const fromServer = fieldErrors(e)
    if (Object.keys(fromServer).some((key) => key in form)) await showErrors(fromServer)
    else formError.value = errorMessage(e)
    return
  }

  try {
    await uploadDocument(documentType.value, file.value!)
    toast.success(t('register.done'))
    await router.replace({ name: 'student-home' })
  } catch (e) {
    toast.error(t('register.documentFailed', { reason: errorMessage(e) }))
    await router.replace({ name: 'student-documents' })
  }
}
</script>

<template>
  <main class="flex min-h-dvh flex-col bg-paper sm:items-center sm:px-5 sm:py-10">
    <div
      class="flex h-[calc(3.5rem+env(safe-area-inset-top))] shrink-0 items-center bg-surface px-5 pt-[env(safe-area-inset-top)] sm:hidden"
    >
      <BrandLogo class="h-9 w-[74.6px]" />
    </div>
    <form
      ref="formElement"
      class="flex w-full flex-1 flex-col sm:max-w-[720px] sm:flex-none sm:rounded-2xl sm:border sm:border-soft sm:bg-surface sm:shadow-dialog"
      novalidate
      @submit.prevent="submit"
    >
      <header class="flex items-center gap-2 border-b border-soft px-5 py-2 sm:px-8 sm:py-4">
        <RouterLink
          :to="{ name: 'login', params: { role: 'student' } }"
          :aria-label="$t('register.back')"
          class="focus-ring -ms-2 grid size-10 shrink-0 place-items-center rounded-sm text-primary hover:bg-mist-2"
        >
          <FigmaIcon :icon="IconBack" />
        </RouterLink>
        <h1 class="min-w-0 flex-1 type-screen-title text-heading">{{ $t('register.title') }}</h1>
      </header>

      <div class="flex-1 px-5 pt-4 pb-6 sm:px-8">
        <p class="type-supporting text-muted">{{ $t('register.intro') }}</p>
        <NoteBox v-if="listsFailed" tone="err" live class="mt-3.5">
          {{ $t('register.listsFailed') }}
          <template #action>
            <AppButton variant="secondary" size="sm" :loading="listsRetrying" @click="retryLists">
              {{ $t('common.retry') }}
            </AppButton>
          </template>
        </NoteBox>

        <div class="mt-3.5 grid gap-3.5 sm:grid-cols-2 sm:gap-x-5 sm:gap-y-4.5">
          <FormField
            v-slot="{ id, describedBy, invalid }"
            :label="$t('register.fullName')"
            :error="errors.full_name"
          >
            <TextInput
              :id="id"
              v-model="form.full_name"
              autocomplete="name"
              maxlength="255"
              :invalid="invalid"
              :aria-describedby="describedBy"
            />
          </FormField>
          <FormField
            v-slot="{ id, describedBy, invalid }"
            :label="$t('register.universityNumber')"
            :error="errors.university_number"
          >
            <TextInput
              :id="id"
              v-model="form.university_number"
              autocomplete="off"
              maxlength="50"
              ltr
              :invalid="invalid"
              :aria-describedby="describedBy"
            />
          </FormField>
          <FormField
            v-slot="{ id, describedBy, invalid }"
            :label="$t('register.year')"
            :error="errors.academic_year"
          >
            <SelectInput
              :id="id"
              v-model="form.academic_year"
              :options="yearOptions"
              :placeholder="years.isLoading.value ? $t('states.loading') : undefined"
              :disabled="!yearOptions.length"
              :invalid="invalid"
              :aria-describedby="describedBy"
            />
          </FormField>
          <FormField
            v-slot="{ id, describedBy, invalid }"
            :label="$t('register.university')"
            :error="errors.university_id"
          >
            <SelectInput
              :id="id"
              v-model="form.university_id"
              :options="universityOptions"
              :placeholder="universities.isLoading.value ? $t('states.loading') : undefined"
              :disabled="!universityOptions.length"
              :invalid="invalid"
              :aria-describedby="describedBy"
            />
          </FormField>
          <!-- The platform has one faculty: shown as in the frame, not sent (the API has no such field). -->
          <FormField v-slot="{ id }" :label="$t('register.faculty')">
            <TextInput :id="id" :model-value="$t('register.dentistry')" readonly />
          </FormField>
          <FormField
            v-slot="{ id, describedBy, invalid }"
            :label="$t('register.phone')"
            :error="errors.phone"
          >
            <TextInput
              :id="id"
              v-model="form.phone"
              type="tel"
              autocomplete="tel"
              maxlength="30"
              ltr
              :invalid="invalid"
              :aria-describedby="describedBy"
            />
          </FormField>
          <FormField
            v-slot="{ id, describedBy, invalid }"
            :label="$t('auth.email')"
            :error="errors.email"
          >
            <TextInput
              :id="id"
              v-model="form.email"
              type="email"
              autocomplete="username"
              maxlength="255"
              ltr
              :invalid="invalid"
              :aria-describedby="describedBy"
            />
          </FormField>
          <FormField
            v-slot="{ id, describedBy, invalid }"
            :label="$t('auth.password')"
            :hint="$t('register.passwordHint')"
            :error="errors.password"
          >
            <TextInput
              :id="id"
              v-model="form.password"
              type="password"
              autocomplete="new-password"
              maxlength="255"
              ltr
              :invalid="invalid"
              :aria-describedby="describedBy"
            />
          </FormField>
          <HeardFromField v-model="heardFrom" />
          <div class="flex flex-col gap-3.5 sm:col-span-2">
            <DocumentFields
              v-model:type="documentType"
              v-model:file="file"
              :error="errors.document"
            />
          </div>
        </div>
      </div>

      <footer
        class="sticky bottom-0 flex flex-col gap-2 border-t border-soft bg-paper px-5 pt-3 pb-[calc(1.125rem+env(safe-area-inset-bottom))] sm:rounded-b-2xl sm:bg-surface sm:px-8"
      >
        <NoteBox v-if="formError" tone="err" live>
          {{ formError }}
          <template v-if="lockout.active.value">
            ({{ formatWait(lockout.remaining.value) }})
          </template>
        </NoteBox>
        <AppButton type="submit" block :loading="busy" :disabled="lockout.active.value">
          {{ busy ? $t('register.submitting') : $t('register.submit') }}
        </AppButton>
      </footer>
    </form>
  </main>
</template>
