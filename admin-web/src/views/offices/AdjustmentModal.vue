<script setup lang="ts">
/**
 * Manual ledger adjustment (permission `offices.adjust`; no frame, design_questions #74). Two steps in
 * one modal: the form (increase or decrease what the office owes, a positive amount, a required reason,
 * an optional reference), then a review of the signed entry and the balance after it, confirmed by
 * «تسجيل التسوية». The amount is sent as a signed integer. Nothing is ever posted without that click,
 * including when the form was prefilled from a disabled prepaid batch (`prefill`).
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { financeKeys, postAdjustment, type OfficeDetail } from '@/api/finance'
import { NAV_BADGES_KEY } from '@/composables/useNavBadges'
import { useToastStore } from '@/stores/toast'
import { errorMessage, fieldErrors } from '@/lib/errorMessage'
import {
  MAX_AMOUNT,
  formatSignedMoney,
  formatSignedMoneyExplicit,
  signedAdjustment,
} from '@/lib/money'
import AppModal from '@/components/ui/AppModal.vue'
import AppButton from '@/components/ui/AppButton.vue'
import FormField from '@/components/ui/FormField.vue'
import TextInput from '@/components/ui/TextInput.vue'
import MoneyInput from '@/components/ui/MoneyInput.vue'
import RadioCards from '@/components/ui/RadioCards.vue'
import NoteBox from '@/components/ui/NoteBox.vue'

export interface AdjustmentPrefill {
  direction: 'increase' | 'decrease'
  amount: number
  reason: string
  ref: string | null
}

const props = defineProps<{ office: OfficeDetail; prefill?: AdjustmentPrefill | null }>()
const open = defineModel<boolean>('open', { required: true })
const { t } = useI18n()
const queryClient = useQueryClient()
const toast = useToastStore()

const step = ref<'form' | 'review'>('form')
const direction = ref<string | undefined>(undefined)
const amount = ref<number | null>(null)
const reason = ref('')
const reference = ref('')
const errors = ref<Record<string, string>>({})
const formError = ref<string | null>(null)

watch(
  open,
  (isOpen) => {
    if (!isOpen) return
    step.value = 'form'
    direction.value = props.prefill?.direction
    amount.value = props.prefill ? Math.abs(props.prefill.amount) : null
    reason.value = props.prefill?.reason ?? ''
    reference.value = props.prefill?.ref ?? ''
    errors.value = {}
    formError.value = null
  },
  { immediate: true },
)

const directionOptions = computed(() => [
  {
    value: 'increase',
    title: t('finance.adjust.increase'),
    description: t('finance.adjust.increaseHint'),
  },
  {
    value: 'decrease',
    title: t('finance.adjust.decrease'),
    description: t('finance.adjust.decreaseHint'),
  },
])

const signed = computed(() =>
  direction.value && amount.value
    ? signedAdjustment(direction.value as 'increase' | 'decrease', amount.value)
    : 0,
)

function review() {
  const e: Record<string, string> = {}
  if (!direction.value) e.direction = t('finance.adjust.directionRequired')
  if (!amount.value || amount.value <= 0) e.amount = t('finance.adjust.amountRequired')
  else if (amount.value > MAX_AMOUNT) e.amount = t('finance.payment.amountTooLarge')
  if (!reason.value.trim()) e.reason = t('finance.adjust.reasonRequired')
  errors.value = e
  formError.value = null
  if (Object.keys(e).length === 0) step.value = 'review'
}

const mutation = useMutation({
  mutationFn: () =>
    postAdjustment(props.office.id, {
      amount: signed.value,
      reason: reason.value.trim(),
      ref: reference.value.trim() || null,
    }),
  onSuccess: async (result) => {
    toast.success(t('finance.adjust.done', { amount: formatSignedMoney(result.entry.amount) }))
    open.value = false
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: financeKeys.all }),
      queryClient.invalidateQueries({ queryKey: NAV_BADGES_KEY }),
    ])
  },
  onError: (e) => {
    // Field errors go back to the form; anything else stays on the review step.
    const fields = fieldErrors(e)
    if (Object.keys(fields).length) {
      errors.value = fields
      step.value = 'form'
    } else {
      formError.value = errorMessage(e)
    }
  },
})
</script>

<template>
  <AppModal
    v-model:open="open"
    :title="
      step === 'form'
        ? t('finance.adjust.title', { office: office.name })
        : t('finance.adjust.reviewTitle')
    "
    :persistent="mutation.isPending.value"
  >
    <form
      v-if="step === 'form'"
      id="adjustment-form"
      class="flex flex-col gap-4"
      novalidate
      @submit.prevent="review"
    >
      <div class="flex flex-col gap-1.5">
        <span class="type-label text-secondary">{{ t('finance.adjust.direction') }}</span>
        <RadioCards
          v-model="direction"
          :options="directionOptions"
          :label="t('finance.adjust.direction')"
          :invalid="!!errors.direction"
        />
        <p v-if="errors.direction" class="type-meta text-error" role="alert">
          {{ errors.direction }}
        </p>
      </div>
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="t('finance.adjust.amount')"
        :error="errors.amount"
      >
        <MoneyInput :id="id" v-model="amount" :invalid="invalid" :aria-describedby="describedBy" />
      </FormField>
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="t('finance.adjust.reason')"
        :error="errors.reason"
      >
        <TextInput
          :id="id"
          v-model="reason"
          :placeholder="t('finance.adjust.reasonPlaceholder')"
          :invalid="invalid"
          :aria-describedby="describedBy"
          maxlength="255"
        />
      </FormField>
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="t('finance.adjust.ref')"
        :error="errors.ref"
        optional
      >
        <TextInput
          :id="id"
          v-model="reference"
          ltr
          mono
          :placeholder="t('finance.adjust.refPlaceholder')"
          :invalid="invalid"
          :aria-describedby="describedBy"
          maxlength="100"
          autocomplete="off"
        />
      </FormField>
      <p class="type-meta text-muted">{{ t('finance.statement.appendOnly') }}</p>
    </form>

    <div v-else class="flex flex-col gap-4">
      <dl
        class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2.5"
        :aria-label="t('finance.adjust.reviewTitle')"
      >
        <dt class="type-supporting text-muted">{{ t('finance.adjust.summary.office') }}</dt>
        <dd class="text-end type-label text-primary">{{ office.name }}</dd>
        <dt class="type-supporting text-muted">{{ t('finance.adjust.summary.direction') }}</dt>
        <dd class="text-end type-label text-primary">
          {{
            direction === 'increase' ? t('finance.adjust.increase') : t('finance.adjust.decrease')
          }}
        </dd>
        <dt class="type-supporting text-muted">{{ t('finance.adjust.summary.amount') }}</dt>
        <dd
          :class="['text-end type-label-strong', signed < 0 ? 'text-success' : 'text-primary']"
          data-testid="adjustment-signed"
        >
          {{ formatSignedMoneyExplicit(signed) }}
        </dd>
        <dt class="type-supporting text-muted">{{ t('finance.adjust.summary.balanceAfter') }}</dt>
        <dd class="text-end type-label text-primary">
          {{ formatSignedMoney(office.balance + signed) }}
        </dd>
        <dt class="type-supporting text-muted">{{ t('finance.adjust.summary.reason') }}</dt>
        <dd class="text-end type-label break-words text-primary">{{ reason.trim() }}</dd>
        <template v-if="reference.trim()">
          <dt class="type-supporting text-muted">{{ t('finance.adjust.summary.ref') }}</dt>
          <dd class="text-end type-mono text-primary">
            <bdi dir="ltr">{{ reference.trim() }}</bdi>
          </dd>
        </template>
      </dl>
      <NoteBox tone="warn">{{ t('finance.statement.appendOnly') }}</NoteBox>
      <NoteBox v-if="formError" tone="err" live>{{ formError }}</NoteBox>
    </div>

    <template #footer>
      <template v-if="step === 'form'">
        <AppButton variant="secondary" @click="open = false">{{ t('common.cancel') }}</AppButton>
        <AppButton type="submit" form="adjustment-form">{{ t('finance.adjust.review') }}</AppButton>
      </template>
      <template v-else>
        <AppButton variant="secondary" :disabled="mutation.isPending.value" @click="step = 'form'">
          {{ t('finance.adjust.back') }}
        </AppButton>
        <AppButton :loading="mutation.isPending.value" @click="mutation.mutate()">
          {{ t('finance.adjust.confirm') }}
        </AppButton>
      </template>
    </template>
  </AppModal>
</template>
