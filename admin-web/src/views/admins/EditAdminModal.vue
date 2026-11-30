<script setup lang="ts">
/**
 * Edit a panel user (no frame): rename, change role, activate / deactivate. PATCH sends only what
 * changed. A role change or a deactivation goes through a confirmation step that says what happens
 * (deactivating signs the person out everywhere). `cannot_change_own_access` (403) and
 * `last_super_admin` (409) are explained; the own row never opens this modal, the 403 is still handled.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { ROLES, adminKeys, updateAdmin, type AdminRow } from '@/api/admins'
import type { Role } from '@/stores/session'
import { useToastStore } from '@/stores/toast'
import { errorMessage, fieldErrors } from '@/lib/errorMessage'
import { adminPatch, editConfirmations } from '@/lib/dashboard'
import { formatNumber } from '@/lib/format'
import AppModal from '@/components/ui/AppModal.vue'
import AppButton from '@/components/ui/AppButton.vue'
import FormField from '@/components/ui/FormField.vue'
import TextInput from '@/components/ui/TextInput.vue'
import RadioCards from '@/components/ui/RadioCards.vue'
import CheckboxCard from '@/components/ui/CheckboxCard.vue'
import NoteBox from '@/components/ui/NoteBox.vue'

const props = defineProps<{ admin: AdminRow }>()
const open = defineModel<boolean>('open', { required: true })
const { t } = useI18n()
const queryClient = useQueryClient()
const toast = useToastStore()

const step = ref<'form' | 'confirm'>('form')
const name = ref('')
const role = ref<string | undefined>(undefined)
const active = ref(true)
const errors = ref<Record<string, string>>({})
const formError = ref<string | null>(null)

watch(
  open,
  (isOpen) => {
    if (!isOpen) return
    step.value = 'form'
    name.value = props.admin.full_name
    role.value = props.admin.role
    active.value = props.admin.is_active
    errors.value = {}
    formError.value = null
  },
  { immediate: true },
)

const roleOptions = computed(() =>
  ROLES.map((r) => ({
    value: r,
    title: t(`admins.roleNames.${r}`),
    description: t(`admins.roleDescriptions.${r}`),
  })),
)
const patch = computed(() =>
  adminPatch(props.admin, {
    full_name: name.value,
    role: role.value as Role,
    is_active: active.value,
  }),
)
const confirmations = computed(() => editConfirmations(props.admin, patch.value))

const mutation = useMutation({
  mutationFn: () => updateAdmin(props.admin.id, patch.value),
  onSuccess: async (result) => {
    toast.success(t('admins.form.saved'))
    if (result.revoked_tokens > 0 || patch.value.is_active === false) {
      toast.info(
        t('admins.form.signedOut', {
          name: result.full_name,
          count: formatNumber(result.revoked_tokens),
        }),
      )
    }
    open.value = false
    await queryClient.invalidateQueries({ queryKey: adminKeys.all })
  },
  onError: (e) => {
    const fields = fieldErrors(e)
    if (Object.keys(fields).length) {
      errors.value = fields
      step.value = 'form'
    } else {
      formError.value = errorMessage(e)
    }
  },
})

function next() {
  errors.value = {}
  formError.value = null
  if (!name.value.trim()) {
    errors.value = { full_name: t('admins.form.nameRequired') }
    return
  }
  if (Object.keys(patch.value).length === 0) {
    formError.value = t('admins.form.noChanges')
    return
  }
  if (confirmations.value.length) step.value = 'confirm'
  else mutation.mutate()
}
</script>

<template>
  <AppModal
    v-model:open="open"
    :title="
      step === 'form'
        ? t('admins.form.editTitle', { name: admin.full_name })
        : t('admins.confirm.title', { name: admin.full_name })
    "
    :persistent="mutation.isPending.value"
  >
    <form
      v-if="step === 'form'"
      id="edit-admin-form"
      class="flex flex-col gap-4"
      novalidate
      @submit.prevent="next"
    >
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
      <div class="flex flex-col gap-1.5">
        <span class="type-label text-secondary">{{ t('admins.form.role') }}</span>
        <RadioCards v-model="role" :options="roleOptions" :label="t('admins.form.role')" />
      </div>
      <CheckboxCard
        v-model="active"
        :title="t('admins.form.active')"
        :description="t('admins.form.activeHint')"
      />
      <NoteBox v-if="formError" tone="err" live>{{ formError }}</NoteBox>
    </form>
    <div v-else class="flex flex-col gap-3">
      <NoteBox v-if="confirmations.includes('role')" tone="warn">
        {{
          t('admins.confirm.role', {
            from: t(`admins.roleNames.${admin.role}`),
            to: t(`admins.roleNames.${role}`),
          })
        }}
      </NoteBox>
      <NoteBox v-if="confirmations.includes('deactivate')" tone="err">{{
        t('admins.confirm.deactivate')
      }}</NoteBox>
      <NoteBox v-if="formError" tone="err" live>{{ formError }}</NoteBox>
    </div>
    <template #footer>
      <template v-if="step === 'form'">
        <AppButton variant="secondary" @click="open = false">{{ t('common.cancel') }}</AppButton>
        <AppButton type="submit" form="edit-admin-form" :loading="mutation.isPending.value">
          {{ t('admins.form.save') }}
        </AppButton>
      </template>
      <template v-else>
        <AppButton variant="secondary" :disabled="mutation.isPending.value" @click="step = 'form'">
          {{ t('admins.confirm.back') }}
        </AppButton>
        <AppButton
          :variant="confirmations.includes('deactivate') ? 'danger' : 'primary'"
          :loading="mutation.isPending.value"
          @click="mutation.mutate()"
        >
          {{ t('admins.confirm.confirm') }}
        </AppButton>
      </template>
    </template>
  </AppModal>
</template>
