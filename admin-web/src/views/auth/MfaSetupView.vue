<script setup lang="ts">
/**
 * MFA enrolment with the restricted token (docs/mfa.md): POST /admin/mfa/setup gives the secret and the
 * otpauth URI (shown as a QR code), POST /admin/mfa/confirm {code} returns the 10 recovery codes (shown
 * once) and a full session token. The secret and the codes stay in this component only.
 */
import { onBeforeUnmount, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import QRCode from 'qrcode'
import { useQueryClient } from '@tanstack/vue-query'
import { useSessionStore } from '@/stores/session'
import { errorMessage, fieldErrors } from '@/lib/errorMessage'
import { toLatinDigits } from '@/lib/digits'
import AuthLayout from '@/components/layout/AuthLayout.vue'
import FormField from '@/components/ui/FormField.vue'
import TextInput from '@/components/ui/TextInput.vue'
import AppButton from '@/components/ui/AppButton.vue'
import NoteBox from '@/components/ui/NoteBox.vue'

const router = useRouter()
const session = useSessionStore()
const queryClient = useQueryClient()
const { t } = useI18n()

const stage = ref<'intro' | 'scan' | 'codes'>('intro')
const secret = ref('')
const qrSrc = ref<string | null>(null)
const code = ref('')
const recoveryCodes = ref<string[]>([])
const busy = ref(false)
const error = ref<string | null>(null)
const codeError = ref<string | null>(null)
const copied = ref(false)

async function start() {
  busy.value = true
  error.value = null
  try {
    const data = await session.startMfaSetup()
    secret.value = data.secret
    qrSrc.value = await QRCode.toDataURL(data.otpauth_uri, { margin: 1, width: 192 })
    stage.value = 'scan'
  } catch (e) {
    error.value = errorMessage(e)
  } finally {
    busy.value = false
  }
}

async function confirm() {
  error.value = null
  codeError.value = null
  const value = toLatinDigits(code.value).replace(/\s+/g, '')
  if (!value) {
    codeError.value = t('auth.mfa.codeRequired')
    return
  }
  busy.value = true
  try {
    recoveryCodes.value = await session.confirmMfa(value)
    secret.value = ''
    qrSrc.value = null
    stage.value = 'codes'
  } catch (e) {
    const fields = fieldErrors(e)
    codeError.value = fields.code ?? null
    if (!codeError.value) error.value = errorMessage(e)
  } finally {
    busy.value = false
  }
}

async function copyCodes() {
  try {
    await navigator.clipboard.writeText(recoveryCodes.value.join('\n'))
    copied.value = true
  } catch {
    copied.value = false
  }
}

async function finish() {
  recoveryCodes.value = []
  await router.replace({ name: 'home' })
}

async function logout() {
  await session.logout()
  queryClient.clear()
  await router.replace({ name: 'login', query: { reason: 'logout' } })
}

onBeforeUnmount(() => {
  secret.value = ''
  recoveryCodes.value = []
})
</script>

<template>
  <AuthLayout :title="$t('auth.setup.title')" :subtitle="$t('auth.setup.intro')" :width="520">
    <template v-if="stage === 'intro'">
      <NoteBox v-if="error" tone="err" live>{{ error }}</NoteBox>
      <AppButton block :loading="busy" @click="start">
        {{ busy ? $t('auth.setup.starting') : $t('auth.setup.start') }}
      </AppButton>
    </template>

    <form
      v-else-if="stage === 'scan'"
      class="flex flex-col gap-4"
      novalidate
      @submit.prevent="confirm"
    >
      <p class="type-body text-secondary">{{ $t('auth.setup.step1') }}</p>
      <img
        v-if="qrSrc"
        :src="qrSrc"
        :alt="$t('auth.setup.qrAlt')"
        width="192"
        height="192"
        class="mx-auto size-48 rounded-sm border border-soft bg-surface p-1"
      />
      <p class="type-body text-secondary">{{ $t('auth.setup.step2') }}</p>
      <p
        class="rounded-md bg-mist-2 px-3.5 py-3 text-center type-mono-field break-all text-primary"
        dir="ltr"
      >
        {{ secret }}
      </p>
      <p class="type-body text-secondary">{{ $t('auth.setup.step3') }}</p>
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="$t('auth.mfa.code')"
        :error="codeError"
      >
        <TextInput
          :id="id"
          v-model="code"
          inputmode="numeric"
          autocomplete="one-time-code"
          maxlength="10"
          mono
          ltr
          :invalid="invalid"
          :aria-describedby="describedBy"
        />
      </FormField>
      <NoteBox v-if="error" tone="err" live>{{ error }}</NoteBox>
      <AppButton type="submit" block :loading="busy">
        {{ busy ? $t('auth.setup.confirming') : $t('auth.setup.confirm') }}
      </AppButton>
    </form>

    <template v-else>
      <NoteBox tone="warn" :title="$t('auth.setup.recoveryTitle')">{{
        $t('auth.setup.recoveryIntro')
      }}</NoteBox>
      <ul class="grid grid-cols-2 gap-2" dir="ltr" :aria-label="$t('auth.setup.recoveryTitle')">
        <li
          v-for="c in recoveryCodes"
          :key="c"
          class="rounded-xs bg-mist-2 px-3 py-2 text-center type-mono-field text-primary"
        >
          {{ c }}
        </li>
      </ul>
      <div class="flex flex-wrap justify-end gap-2.5">
        <AppButton variant="secondary" @click="copyCodes">
          {{ copied ? $t('auth.setup.copied') : $t('auth.setup.copy') }}
        </AppButton>
        <AppButton @click="finish">{{ $t('auth.setup.recoverySaved') }}</AppButton>
      </div>
    </template>

    <button
      v-if="stage !== 'codes'"
      type="button"
      class="focus-ring self-start type-link text-secondary underline"
      @click="logout"
    >
      {{ $t('auth.setup.logout') }}
    </button>
  </AuthLayout>
</template>
