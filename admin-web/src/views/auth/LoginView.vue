<script setup lang="ts">
/**
 * Two-step admin login (docs/mfa.md). Step 1: email + password. The answer is either a session, an MFA
 * challenge (step 2: a 6-digit TOTP code or a recovery code, single-use challenge valid 5 minutes), or a
 * restricted token for an admin who must enrol first (→ /mfa/setup).
 */
import { computed, nextTick, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useSessionStore } from '@/stores/session'
import { isApiError } from '@/api/errors'
import { errorMessage, fieldErrors, formatWait } from '@/lib/errorMessage'
import { toLatinDigits } from '@/lib/digits'
import { useCountdown, formatClock } from '@/composables/useCountdown'
import AuthLayout from '@/components/layout/AuthLayout.vue'
import FormField from '@/components/ui/FormField.vue'
import TextInput from '@/components/ui/TextInput.vue'
import AppButton from '@/components/ui/AppButton.vue'
import NoteBox from '@/components/ui/NoteBox.vue'

const route = useRoute()
const router = useRouter()
const session = useSessionStore()
const { t } = useI18n()

const step = ref<'credentials' | 'mfa'>('credentials')
// The form of each step replaces the other: move the keyboard focus to its first field, so focus never
// falls back to <body> (F6 accessibility).
const credentialsForm = ref<HTMLFormElement | null>(null)
const mfaForm = ref<HTMLFormElement | null>(null)
watch(step, async (value) => {
  await nextTick()
  const form = value === 'mfa' ? mfaForm.value : credentialsForm.value
  form?.querySelector<HTMLInputElement>('input')?.focus()
})
const email = ref('')
const password = ref('')
const challenge = ref('')
const code = ref('')
const useRecovery = ref(false)
const busy = ref(false)
const formError = ref<string | null>(null)
const errors = ref<Record<string, string>>({})

const lockout = useCountdown()
const challengeTimer = useCountdown()

const notice = computed(() => {
  if (route.query.reason === 'expired') return t('auth.sessionExpired')
  if (route.query.reason === 'logout') return t('auth.loggedOut')
  return null
})

function safeRedirect(): string {
  const r = route.query.redirect
  return typeof r === 'string' && r.startsWith('/') && !r.startsWith('//') ? r : '/home'
}

function handleError(e: unknown) {
  errors.value = fieldErrors(e)
  if (isApiError(e) && e.isRateLimited && e.retryAfter) lockout.start(e.retryAfter)
  formError.value = Object.keys(errors.value).length ? null : errorMessage(e)
}

async function submitCredentials() {
  formError.value = null
  errors.value = {}
  if (!email.value.trim() || !password.value) {
    formError.value = t('auth.required')
    return
  }
  busy.value = true
  try {
    const outcome = await session.login(email.value.trim(), password.value)
    if (outcome.kind === 'session') {
      await router.replace(safeRedirect())
    } else if (outcome.kind === 'setup') {
      await router.replace({ name: 'mfa-setup' })
    } else {
      challenge.value = outcome.challenge
      challengeTimer.start(outcome.expiresIn)
      code.value = ''
      step.value = 'mfa'
    }
  } catch (e) {
    handleError(e)
  } finally {
    busy.value = false
    password.value = step.value === 'mfa' ? '' : password.value
  }
}

function backToCredentials(message?: string) {
  step.value = 'credentials'
  challenge.value = ''
  code.value = ''
  challengeTimer.reset()
  formError.value = message ?? null
}

function toggleRecovery() {
  useRecovery.value = !useRecovery.value
  code.value = ''
}

async function submitCode() {
  formError.value = null
  errors.value = {}
  if (!challengeTimer.active.value) {
    backToCredentials(t('auth.mfa.expired'))
    return
  }
  const value = toLatinDigits(code.value).replace(/\s+/g, '')
  if (!value) {
    formError.value = t('auth.mfa.codeRequired')
    return
  }
  busy.value = true
  try {
    await session.completeMfa(
      challenge.value,
      useRecovery.value ? { recoveryCode: value } : { code: value },
    )
    await router.replace(safeRedirect())
  } catch (e) {
    if (
      isApiError(e) &&
      (e.code === 'mfa_challenge_invalid' || e.code === 'mfa_challenge_locked')
    ) {
      backToCredentials(errorMessage(e))
    } else if (
      isApiError(e) &&
      e.code === 'mfa_code_invalid' &&
      typeof e.details.attempts_left === 'number'
    ) {
      formError.value = t('auth.mfa.attemptsLeft', {
        count: new Intl.NumberFormat('ar-EG').format(e.details.attempts_left),
      })
    } else {
      handleError(e)
    }
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <AuthLayout
    :title="step === 'credentials' ? $t('auth.title') : $t('auth.mfa.title')"
    :subtitle="step === 'credentials' ? $t('auth.subtitle') : $t('auth.mfa.subtitle')"
  >
    <NoteBox v-if="notice && step === 'credentials' && !formError" tone="info">{{
      notice
    }}</NoteBox>

    <form
      v-if="step === 'credentials'"
      ref="credentialsForm"
      class="flex flex-col gap-4"
      novalidate
      @submit.prevent="submitCredentials"
    >
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="$t('auth.email')"
        :error="errors.email"
      >
        <TextInput
          :id="id"
          v-model="email"
          type="email"
          autocomplete="username"
          ltr
          :invalid="invalid"
          :aria-describedby="describedBy"
          required
        />
      </FormField>
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="$t('auth.password')"
        :error="errors.password"
      >
        <TextInput
          :id="id"
          v-model="password"
          type="password"
          autocomplete="current-password"
          ltr
          :invalid="invalid"
          :aria-describedby="describedBy"
          required
        />
      </FormField>
      <NoteBox v-if="formError" tone="err" live>
        {{ formError }}
        <template v-if="lockout.active.value">
          ({{ formatWait(lockout.remaining.value) }})</template
        >
      </NoteBox>
      <AppButton type="submit" block :loading="busy" :disabled="lockout.active.value">
        {{ busy ? $t('auth.submitting') : $t('auth.submit') }}
      </AppButton>
    </form>

    <form v-else ref="mfaForm" class="flex flex-col gap-4" novalidate @submit.prevent="submitCode">
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="useRecovery ? $t('auth.mfa.recoveryCode') : $t('auth.mfa.code')"
        :error="errors.code ?? errors.recovery_code"
      >
        <TextInput
          :id="id"
          v-model="code"
          :inputmode="useRecovery ? 'text' : 'numeric'"
          autocomplete="one-time-code"
          :maxlength="useRecovery ? 20 : 10"
          mono
          ltr
          :invalid="invalid"
          :aria-describedby="describedBy"
          required
        />
      </FormField>
      <p class="type-meta text-muted" aria-live="off">
        {{ $t('auth.mfa.expiresIn', { time: formatClock(challengeTimer.remaining.value) }) }}
      </p>
      <NoteBox v-if="formError" tone="err" live>
        {{ formError }}
        <template v-if="lockout.active.value">
          ({{ formatWait(lockout.remaining.value) }})</template
        >
      </NoteBox>
      <AppButton type="submit" block :loading="busy" :disabled="lockout.active.value">
        {{ busy ? $t('auth.mfa.submitting') : $t('auth.mfa.submit') }}
      </AppButton>
      <div class="flex flex-wrap justify-between gap-2 type-link">
        <button type="button" class="focus-ring text-brand-text underline" @click="toggleRecovery">
          {{ useRecovery ? $t('auth.mfa.useCode') : $t('auth.mfa.useRecovery') }}
        </button>
        <button
          type="button"
          class="focus-ring text-secondary underline"
          @click="backToCredentials()"
        >
          {{ $t('auth.mfa.back') }}
        </button>
      </div>
    </form>
  </AuthLayout>
</template>
