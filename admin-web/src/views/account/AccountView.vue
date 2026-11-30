<script setup lang="ts">
/**
 * My account (every role; no frame). The profile from GET /admin/me and the password change
 * (POST /admin/me/password): current password, new password (≥ 12, not the email, different from the
 * current one) and its confirmation. On success the server signs out every OTHER session and keeps this
 * one; the page says so. 422 errors go under their fields; the 429 throttle shows a countdown.
 * The password fields are cleared after every attempt.
 */
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useMutation } from '@tanstack/vue-query'
import { changeOwnPassword } from '@/api/admins'
import { isApiError } from '@/api/errors'
import { useSessionStore } from '@/stores/session'
import { useCountdown } from '@/composables/useCountdown'
import { errorMessage, fieldErrors, formatWait } from '@/lib/errorMessage'
import { passwordProblem } from '@/lib/dashboard'
import { formatNumber } from '@/lib/format'
import PageHeader from '@/components/ui/PageHeader.vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppPill from '@/components/ui/AppPill.vue'
import FormField from '@/components/ui/FormField.vue'
import TextInput from '@/components/ui/TextInput.vue'
import NoteBox from '@/components/ui/NoteBox.vue'

const { t } = useI18n()
const session = useSessionStore()
const admin = computed(() => session.admin)

const current = ref('')
const next = ref('')
const confirm = ref('')
const errors = ref<Record<string, string>>({})
const formError = ref<string | null>(null)
const done = ref<number | null>(null)
const throttle = useCountdown()

const mutation = useMutation({
  mutationFn: () => changeOwnPassword(current.value, next.value),
  onSuccess: (result) => {
    done.value = result.revoked_tokens
    current.value = ''
    next.value = ''
    confirm.value = ''
  },
  onError: (e) => {
    current.value = ''
    if (isApiError(e) && e.isRateLimited) {
      throttle.start(e.retryAfter ?? 60)
      formError.value = null
      errors.value = {}
      return
    }
    const fields = fieldErrors(e)
    errors.value = fields
    formError.value = Object.keys(fields).length ? null : errorMessage(e)
  },
})

function submit() {
  done.value = null
  const e: Record<string, string> = {}
  if (!current.value) e.current_password = t('account.currentRequired')
  const problem = passwordProblem(next.value, { email: admin.value?.email, confirm: confirm.value })
  if (problem === 'mismatch') e.confirm = t('password.mismatch')
  else if (problem) e.new_password = t(`password.${problem}`)
  errors.value = e
  formError.value = null
  if (Object.keys(e).length === 0) mutation.mutate()
}
</script>

<template>
  <PageHeader :title="t('account.title')" :description="t('account.description')" />

  <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-2">
    <section
      class="flex flex-col gap-4 rounded-xl border border-soft bg-surface p-5 shadow-card"
      aria-labelledby="profile-title"
    >
      <h2 id="profile-title" class="type-section-title text-primary">{{ t('account.profile') }}</h2>
      <dl v-if="admin" class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2.5">
        <dt class="type-supporting text-muted">{{ t('account.name') }}</dt>
        <dd class="text-end type-label text-primary">{{ admin.full_name }}</dd>
        <dt class="type-supporting text-muted">{{ t('account.email') }}</dt>
        <dd class="text-end type-label text-primary">
          <bdi dir="ltr">{{ admin.email }}</bdi>
        </dd>
        <dt class="type-supporting text-muted">{{ t('account.role') }}</dt>
        <dd class="text-end type-label text-primary">{{ t(`admins.roleNames.${admin.role}`) }}</dd>
        <dt class="type-supporting text-muted">{{ t('account.mfa') }}</dt>
        <dd class="text-end">
          <AppPill :tone="admin.mfa_enabled ? 'succ' : 'neu'">
            {{ admin.mfa_enabled ? t('admins.mfaOn') : t('admins.mfaOff') }}
          </AppPill>
        </dd>
      </dl>
    </section>

    <form
      class="flex flex-col gap-4 rounded-xl border border-soft bg-surface p-5 shadow-card"
      novalidate
      aria-labelledby="password-title"
      @submit.prevent="submit"
    >
      <h2 id="password-title" class="type-section-title text-primary">
        {{ t('account.changeTitle') }}
      </h2>
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="t('account.current')"
        :error="errors.current_password"
      >
        <TextInput
          :id="id"
          v-model="current"
          type="password"
          ltr
          autocomplete="current-password"
          :invalid="invalid"
          :aria-describedby="describedBy"
        />
      </FormField>
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="t('account.new')"
        :hint="t('account.newHint')"
        :error="errors.new_password"
      >
        <TextInput
          :id="id"
          v-model="next"
          type="password"
          ltr
          autocomplete="new-password"
          :invalid="invalid"
          :aria-describedby="describedBy"
          maxlength="255"
        />
      </FormField>
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="t('account.confirm')"
        :error="errors.confirm"
      >
        <TextInput
          :id="id"
          v-model="confirm"
          type="password"
          ltr
          autocomplete="new-password"
          :invalid="invalid"
          :aria-describedby="describedBy"
          maxlength="255"
        />
      </FormField>
      <NoteBox v-if="done !== null" tone="ok" live>{{
        t('account.done', { count: formatNumber(done) })
      }}</NoteBox>
      <NoteBox v-if="throttle.active.value" tone="warn" live>
        {{ t('account.throttled', { time: formatWait(throttle.remaining.value) }) }}
      </NoteBox>
      <NoteBox v-if="formError" tone="err" live>{{ formError }}</NoteBox>
      <AppButton
        type="submit"
        :loading="mutation.isPending.value"
        :disabled="throttle.active.value"
      >
        {{ t('account.submit') }}
      </AppButton>
    </form>
  </div>
</template>
