<script setup lang="ts">
/**
 * Email and password sign-in for one role, from the URL (frame 01). The frame says «email or phone», but
 * the API accepts the email only.
 */
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useSessionStore } from '@/stores/session'
import { useToastStore } from '@/stores/toast'
import { HOME_ROUTE } from '@/app/navigation'
import type { AppRole } from '@/api/roles'
import { isApiError } from '@/api/errors'
import { errorMessage, fieldErrors, formatWait } from '@/lib/errorMessage'
import { useCountdown } from '@/composables/useCountdown'
import AuthLayout from '@/components/layout/AuthLayout.vue'
import FormField from '@/components/ui/FormField.vue'
import TextInput from '@/components/ui/TextInput.vue'
import AppButton from '@/components/ui/AppButton.vue'
import NoteBox from '@/components/ui/NoteBox.vue'

const props = defineProps<{ role: AppRole }>()

const route = useRoute()
const router = useRouter()
const session = useSessionStore()
const toast = useToastStore()
const { t } = useI18n()

const email = ref('')
const password = ref('')
const busy = ref(false)
const formError = ref<string | null>(null)
const errors = ref<Record<string, string>>({})
const lockout = useCountdown()
watch([email, password], () => {
  errors.value = {}
  if (!lockout.active.value) formError.value = null
})

const notice = computed(() => {
  if (route.query.reason === 'expired') return t('auth.sessionExpired')
  if (route.query.reason === 'logout') return t('auth.loggedOut')
  return null
})

/** Back to the page that asked for the sign-in, only if it is a page of this role. */
function destination() {
  const redirect = route.query.redirect
  if (typeof redirect === 'string' && redirect.startsWith(`/${props.role}/`)) return redirect
  return { name: HOME_ROUTE[props.role] }
}

async function submit() {
  formError.value = null
  errors.value = {}
  if (!email.value.trim() || !password.value) {
    formError.value = t('auth.required')
    return
  }
  busy.value = true
  try {
    await session.login(props.role, email.value.trim(), password.value)
    await router.replace(destination())
  } catch (e) {
    // Wrong email or password: said under the password (frame 01.1).
    errors.value =
      isApiError(e) && e.code === 'invalid_credentials'
        ? { password: errorMessage(e) }
        : fieldErrors(e)
    if (isApiError(e) && e.isRateLimited && e.retryAfter) lockout.start(e.retryAfter)
    formError.value = Object.keys(errors.value).length ? null : errorMessage(e)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <AuthLayout :title="`${$t('auth.title')} · ${$t(`auth.subtitle.${role}`)}`" hide-title pattern>
    <div v-if="role === 'patient'" class="flex flex-col gap-1.5 text-center">
      <p class="type-label-strong text-primary">{{ $t('auth.patientHello') }}</p>
      <p class="type-supporting text-secondary">{{ $t('auth.patientIntro') }}</p>
    </div>
    <NoteBox v-if="notice && !formError" tone="info">{{ notice }}</NoteBox>
    <form class="flex flex-col gap-4.5" novalidate @submit.prevent="submit">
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
          :placeholder="$t(`auth.emailPlaceholder.${role}`)"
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
          placeholder="••••••••"
          ltr
          :invalid="invalid"
          :aria-describedby="describedBy"
          required
        />
      </FormField>
      <!-- The API has no password reset yet. -->
      <button
        type="button"
        class="focus-ring self-start rounded-xs type-label-strong text-brand-text hover:underline"
        @click="toast.info($t('auth.forgotUnavailable'))"
      >
        {{ $t('auth.forgot') }}
      </button>
      <NoteBox v-if="formError" tone="err" live>
        {{ formError }}
        <template v-if="lockout.active.value">
          ({{ formatWait(lockout.remaining.value) }})
        </template>
      </NoteBox>
      <AppButton type="submit" block :loading="busy" :disabled="lockout.active.value">
        {{ busy ? $t('auth.submitting') : $t('auth.submit') }}
      </AppButton>
    </form>
    <p class="text-center type-supporting text-muted">
      {{ $t('auth.noAccount') }}
      <RouterLink
        :to="{ name: `${role}-register` }"
        class="focus-ring rounded-xs type-label-strong text-brand-text hover:underline"
      >
        {{ $t('auth.createAccount') }}
      </RouterLink>
    </p>
    <p class="text-center type-supporting text-muted">
      {{ $t(`auth.subtitle.${role}`) }} ·
      <RouterLink :to="{ name: 'welcome' }" class="focus-ring rounded-xs underline">
        {{ $t('auth.changeRole') }}
      </RouterLink>
    </p>
  </AuthLayout>
</template>
