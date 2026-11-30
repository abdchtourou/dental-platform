<script setup lang="ts">
/**
 * Settings tab (Figma frame 07, PRD 10-UNI): prefix (locked for good after the first batch), default
 * validity for new tiers, «قبول تفعيل البطاقات» (switching it off asks for confirmation: it rejects every
 * activation at once), and the linked offices with «إضافة مكتب».
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import {
  catalogKeys,
  listOffices,
  updateUniversity,
  type University,
  type UniversitySettingsInput,
} from '@/api/catalog'
import { parseWholeNumber } from '@/lib/digits'
import { formatNumber } from '@/lib/format'
import { errorMessage, fieldErrors } from '@/lib/errorMessage'
import { useToastStore } from '@/stores/toast'
import AppButton from '@/components/ui/AppButton.vue'
import FormField from '@/components/ui/FormField.vue'
import TextInput from '@/components/ui/TextInput.vue'
import CheckboxCard from '@/components/ui/CheckboxCard.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import LoadingState from '@/components/ui/LoadingState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import IconPlus from '@/assets/figma/plus.svg?component'
import { Lock } from 'lucide-vue-next'

const props = defineProps<{ university: University; canManage: boolean }>()
const emit = defineEmits<{ addOffice: [] }>()
const { t } = useI18n()
const queryClient = useQueryClient()
const toast = useToastStore()

const prefix = ref('')
const validity = ref('')
const accepts = ref(true)
const formError = ref<string | null>(null)
const errors = ref<Record<string, string>>({})
const confirmPause = ref(false)

function reset() {
  prefix.value = props.university.prefix
  validity.value = formatNumber(props.university.default_validity_days)
  accepts.value = props.university.accepts_activation
}
watch(() => props.university, reset, { immediate: true })
watch(prefix, (v) => {
  const clean = v.toUpperCase().replace(/[^A-Z]/g, '')
  if (clean !== v) prefix.value = clean
})

const offices = useQuery({
  queryKey: computed(() => catalogKeys.offices(props.university.id)),
  queryFn: () => listOffices(props.university.id),
})

const mutation = useMutation({
  mutationFn: (body: UniversitySettingsInput) => updateUniversity(props.university.id, body),
  onSuccess: async () => {
    await queryClient.invalidateQueries({ queryKey: ['universities'] })
    confirmPause.value = false
    toast.success(t('settings.saved'))
  },
  onError: (e) => {
    errors.value = fieldErrors(e)
    formError.value = Object.keys(errors.value).length ? null : errorMessage(e)
    confirmPause.value = false
  },
})

function body(): UniversitySettingsInput | null {
  const days = parseWholeNumber(validity.value)
  if (days === null || days < 1) {
    formError.value = t('settings.validityInvalid')
    return null
  }
  if (!props.university.prefix_locked && !/^[A-Z]{2,4}$/.test(prefix.value)) {
    formError.value = t('universities.form.prefixInvalid')
    return null
  }
  return {
    ...(props.university.prefix_locked || prefix.value === props.university.prefix
      ? {}
      : { prefix: prefix.value }),
    default_validity_days: days,
    accepts_activation: accepts.value,
  }
}

function save() {
  formError.value = null
  errors.value = {}
  const b = body()
  if (!b) return
  if (props.university.accepts_activation && !accepts.value) confirmPause.value = true
  else mutation.mutate(b)
}

function confirmSave() {
  const b = body()
  if (b) mutation.mutate(b)
}
</script>

<template>
  <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-2">
    <form
      class="flex flex-col gap-4 rounded-xl border border-soft bg-surface p-5 shadow-card"
      novalidate
      @submit.prevent="save"
    >
      <h2 class="type-section-title text-primary">{{ t('settings.cardsTitle') }}</h2>
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="t('settings.prefix')"
        :hint="university.prefix_locked ? undefined : t('universities.form.prefixHint')"
        :error="errors.prefix"
      >
        <TextInput
          :id="id"
          v-model="prefix"
          mono
          :disabled="university.prefix_locked || !canManage"
          :invalid="invalid"
          :aria-describedby="university.prefix_locked ? `${id}-locked` : describedBy"
          maxlength="4"
          autocomplete="off"
        />
        <p
          v-if="university.prefix_locked"
          :id="`${id}-locked`"
          class="flex items-center gap-1 type-meta text-muted"
        >
          <Lock :size="18" :stroke-width="1.8" aria-hidden="true" />
          {{ t('settings.prefixLocked') }}
        </p>
      </FormField>
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="t('settings.validity')"
        :error="errors.default_validity_days"
      >
        <TextInput
          :id="id"
          v-model="validity"
          inputmode="numeric"
          :disabled="!canManage"
          :invalid="invalid"
          :aria-describedby="describedBy"
        />
      </FormField>
      <CheckboxCard
        v-model="accepts"
        :title="t('settings.accept')"
        :description="t('settings.acceptHint')"
        :disabled="!canManage"
      />
      <NoteBox v-if="formError" tone="err" live>{{ formError }}</NoteBox>
      <AppButton
        v-if="canManage"
        type="submit"
        block
        :loading="mutation.isPending.value && !confirmPause"
      >
        {{ t('settings.save') }}
      </AppButton>
    </form>

    <section class="flex flex-col gap-3.5 rounded-xl border border-soft bg-surface p-5 shadow-card">
      <h2 class="type-section-title text-primary">{{ t('settings.officesTitle') }}</h2>
      <LoadingState v-if="offices.isPending.value" bare />
      <ErrorState
        v-else-if="offices.error.value"
        :error="offices.error.value"
        @retry="offices.refetch()"
      />
      <p v-else-if="(offices.data.value ?? []).length === 0" class="type-supporting text-muted">
        {{ t('settings.officesEmpty') }}
      </p>
      <ul v-else class="flex flex-col gap-2.5">
        <li
          v-for="office in offices.data.value"
          :key="office.id"
          class="flex min-h-11.5 items-center justify-between gap-3 rounded-md bg-mist-2 px-3.5 py-3"
        >
          <span class="type-body text-primary">{{ office.name }}</span>
          <span class="shrink-0 type-supporting text-muted">{{
            t(`offices.deal.${office.deal_type}`)
          }}</span>
        </li>
      </ul>
      <AppButton v-if="canManage" variant="soft" block @click="emit('addOffice')">
        <template #icon><FigmaIcon :icon="IconPlus" class="size-4" /></template>
        {{ t('settings.addOffice') }}
      </AppButton>
    </section>
  </div>

  <ConfirmDialog
    v-model:open="confirmPause"
    :title="t('settings.pauseTitle')"
    :confirm-label="t('settings.pauseConfirm')"
    :busy="mutation.isPending.value"
    @confirm="confirmSave"
  >
    {{ t('settings.pauseBody', { name: university.name }) }}
  </ConfirmDialog>
</template>
