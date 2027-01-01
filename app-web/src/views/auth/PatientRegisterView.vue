<script setup lang="ts">
/**
 * Patient sign-up. The design signs patients in by phone and SMS code (frames 01, 02); the API has
 * neither, so an account is made with an email and a password. The medical file comes next.
 */
import { reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useSessionStore } from '@/stores/session'
import { isApiError } from '@/api/errors'
import { t } from '@/i18n'
import { toLatinDigits } from '@/lib/digits'
import { errorMessage, fieldErrors, formatWait } from '@/lib/errorMessage'
import { basicsBody, basicsErrors, phoneError, type Basics } from '@/lib/patientProfile'
import type { HeardFrom } from '@/lib/heardFrom'
import { useCountdown } from '@/composables/useCountdown'
import { useFormErrors } from '@/composables/useFormErrors'
import BrandLogo from '@/components/layout/BrandLogo.vue'
import HeardFromField from '@/components/auth/HeardFromField.vue'
import BasicsFields from '@/components/patient/BasicsFields.vue'
import PhoneField from '@/components/patient/PhoneField.vue'
import AppButton from '@/components/ui/AppButton.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import FormField from '@/components/ui/FormField.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import TextInput from '@/components/ui/TextInput.vue'
import IconBack from '@/assets/figma/arrow-right.svg?component'

const MIN_PASSWORD = 8

const router = useRouter()
const session = useSessionStore()

const basics = reactive<Basics>({ full_name: '', age: '', gender: undefined, city: undefined })
const account = reactive({ phone: '', email: '', password: '' })
const heardFrom = ref<HeardFrom>()
const basicsState = useFormErrors(basics)
const accountState = useFormErrors(account)
const { errors: basicsMessages } = basicsState
const { errors: accountMessages } = accountState

const busy = ref(false)
const formError = ref<string | null>(null)
const lockout = useCountdown()
const formElement = ref<HTMLFormElement | null>(null)

function accountErrors(): Record<string, string> {
  const out: Record<string, string> = {}
  const phone = phoneError(account.phone)
  if (phone) out.phone = phone
  if (!/^\S+@\S+\.\S+$/.test(account.email.trim())) out.email = t('register.invalidEmail')
  if (account.password.length < MIN_PASSWORD) out.password = t('register.shortPassword')
  return out
}

/** Puts each message under its field; the first one takes the focus. */
async function show(found: Record<string, string>) {
  const pick = (form: object) =>
    Object.fromEntries(Object.entries(found).filter(([key]) => key in form))
  accountState.errors.value = pick(account)
  await basicsState.show(pick(basics), formElement.value)
}

async function submit() {
  formError.value = null
  const found = { ...basicsErrors(basics), ...accountErrors() }
  await show(found)
  if (Object.keys(found).length) return

  busy.value = true
  try {
    await session.registerAsPatient({
      ...basicsBody(basics),
      phone: toLatinDigits(account.phone.trim()),
      email: account.email.trim(),
      password: account.password,
      heard_from: heardFrom.value,
    })
    await router.replace({ name: 'patient-file' })
  } catch (e) {
    if (isApiError(e) && e.isRateLimited && e.retryAfter) lockout.start(e.retryAfter)
    const fromServer = fieldErrors(e)
    if (Object.keys(fromServer).some((key) => key in basics || key in account)) {
      await show(fromServer)
    } else {
      formError.value = errorMessage(e)
    }
  } finally {
    busy.value = false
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
          :to="{ name: 'login', params: { role: 'patient' } }"
          :aria-label="$t('register.back')"
          class="focus-ring -ms-2 grid size-10 shrink-0 place-items-center rounded-sm text-primary hover:bg-mist-2"
        >
          <FigmaIcon :icon="IconBack" />
        </RouterLink>
        <h1 class="min-w-0 flex-1 type-screen-title text-heading">{{ $t('register.title') }}</h1>
      </header>

      <div class="flex-1 px-5 pt-4 pb-6 sm:px-8">
        <p class="type-supporting text-muted">{{ $t('auth.patientIntro') }}</p>
        <div class="mt-3.5 grid items-start gap-3.5 sm:grid-cols-2 sm:gap-x-5 sm:gap-y-4.5">
          <BasicsFields :model-value="basics" :errors="basicsMessages" />
          <PhoneField
            v-model="account.phone"
            :hint="$t('patientFile.phoneHint')"
            :error="accountMessages.phone"
          />
          <FormField
            v-slot="{ id, describedBy, invalid }"
            :label="$t('auth.email')"
            :hint="$t('patientFile.emailHint')"
            :error="accountMessages.email"
          >
            <TextInput
              :id="id"
              v-model="account.email"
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
            :error="accountMessages.password"
          >
            <TextInput
              :id="id"
              v-model="account.password"
              type="password"
              autocomplete="new-password"
              maxlength="255"
              ltr
              :invalid="invalid"
              :aria-describedby="describedBy"
            />
          </FormField>
          <HeardFromField v-model="heardFrom" />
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
