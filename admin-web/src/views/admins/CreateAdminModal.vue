<script setup lang="ts">
/**
 * «دعوة مستخدم» (frame 61 header button; the form isn't drawn). Full name, email, role and a temporary
 * password (≥ 12 characters, not the email; checked here too). The password can be revealed only while
 * typing; it is cleared when the modal closes and never shown again. A duplicate email (422) goes under
 * the email field.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { Eye, EyeOff } from 'lucide-vue-next'
import { ROLES, adminKeys, createAdmin } from '@/api/admins'
import type { Role } from '@/stores/session'
import { useToastStore } from '@/stores/toast'
import { errorMessage, fieldErrors } from '@/lib/errorMessage'
import { passwordProblem } from '@/lib/dashboard'
import AppModal from '@/components/ui/AppModal.vue'
import AppButton from '@/components/ui/AppButton.vue'
import FormField from '@/components/ui/FormField.vue'
import TextInput from '@/components/ui/TextInput.vue'
import RadioCards from '@/components/ui/RadioCards.vue'
import NoteBox from '@/components/ui/NoteBox.vue'

const open = defineModel<boolean>('open', { required: true })
const { t } = useI18n()
const queryClient = useQueryClient()
const toast = useToastStore()

const name = ref('')
const email = ref('')
const role = ref<string | undefined>(undefined)
const password = ref('')
const reveal = ref(false)
const errors = ref<Record<string, string>>({})
const formError = ref<string | null>(null)

function reset() {
  name.value = ''
  email.value = ''
  role.value = undefined
  password.value = ''
  reveal.value = false
  errors.value = {}
  formError.value = null
}
watch(open, (isOpen) => {
  // Clear on close as well: the password must not stay in memory longer than needed.
  reset()
  if (!isOpen) return
})

const roleOptions = computed(() =>
  ROLES.map((r) => ({
    value: r,
    title: t(`admins.roleNames.${r}`),
    description: t(`admins.roleDescriptions.${r}`),
  })),
)

const mutation = useMutation({
  mutationFn: () =>
    createAdmin({
      full_name: name.value.trim(),
      email: email.value.trim(),
      role: role.value as Role,
      password: password.value,
    }),
  onSuccess: async (admin) => {
    toast.success(t('admins.form.created', { name: admin.full_name }))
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
  if (!name.value.trim()) e.full_name = t('admins.form.nameRequired')
  if (!/^\S+@\S+\.\S+$/.test(email.value.trim())) e.email = t('admins.form.emailRequired')
  if (!role.value) e.role = t('admins.form.roleRequired')
  const problem = passwordProblem(password.value, { email: email.value })
  if (problem) e.password = t(`password.${problem}`)
  errors.value = e
  formError.value = null
  if (Object.keys(e).length === 0) mutation.mutate()
}
</script>

<template>
  <AppModal
    v-model:open="open"
    :title="t('admins.form.createTitle')"
    :persistent="mutation.isPending.value"
  >
    <form id="create-admin-form" class="flex flex-col gap-4" novalidate @submit.prevent="submit">
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="t('admins.form.name')"
        :error="errors.full_name"
      >
        <TextInput
          :id="id"
          v-model="name"
          :invalid="invalid"
          :aria-describedby="describedBy"
          maxlength="255"
        />
      </FormField>
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="t('admins.form.email')"
        :error="errors.email"
      >
        <TextInput
          :id="id"
          v-model="email"
          type="email"
          ltr
          autocomplete="off"
          :invalid="invalid"
          :aria-describedby="describedBy"
          maxlength="255"
        />
      </FormField>
      <div class="flex flex-col gap-1.5">
        <span class="type-label text-secondary">{{ t('admins.form.role') }}</span>
        <RadioCards
          v-model="role"
          :options="roleOptions"
          :label="t('admins.form.role')"
          :invalid="!!errors.role"
        />
        <p v-if="errors.role" class="type-meta text-error" role="alert">{{ errors.role }}</p>
      </div>
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="t('admins.form.password')"
        :hint="t('admins.form.passwordHint')"
        :error="errors.password"
      >
        <div class="relative">
          <TextInput
            :id="id"
            v-model="password"
            :type="reveal ? 'text' : 'password'"
            ltr
            autocomplete="new-password"
            :invalid="invalid"
            :aria-describedby="describedBy"
            maxlength="255"
            class="pe-11"
          />
          <button
            type="button"
            class="focus-ring absolute start-1.5 top-1/2 grid size-8 -translate-y-1/2 place-items-center rounded-xs text-muted hover:bg-mist-2"
            :aria-label="reveal ? t('admins.form.hidePassword') : t('admins.form.showPassword')"
            :aria-pressed="reveal"
            @click="reveal = !reveal"
          >
            <EyeOff v-if="reveal" :size="18" :stroke-width="1.8" aria-hidden="true" />
            <Eye v-else :size="18" :stroke-width="1.8" aria-hidden="true" />
          </button>
        </div>
      </FormField>
      <NoteBox v-if="formError" tone="err" live>{{ formError }}</NoteBox>
    </form>
    <template #footer>
      <AppButton variant="secondary" :disabled="mutation.isPending.value" @click="open = false">
        {{ t('common.cancel') }}
      </AppButton>
      <AppButton type="submit" form="create-admin-form" :loading="mutation.isPending.value">
        {{ t('admins.form.create') }}
      </AppButton>
    </template>
  </AppModal>
</template>
