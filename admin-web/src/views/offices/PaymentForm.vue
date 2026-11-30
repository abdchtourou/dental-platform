<script setup lang="ts">
/**
 * «تسجيل تحصيل نقدي» (Figma frames 37–40): amount (MoneyInput: Arabic-Indic or Latin digits, thousands
 * separators; sent as an integer) and the receipt number (left-to-right). Super admin and auditor only
 * (`offices.collect`); the parent hides it for support.
 *
 * One Idempotency-Key per submission: a retry after a lost answer or a double click reuses it, so the
 * server replays the first answer instead of recording the cash twice. It changes when the amount or
 * the receipt changes (a different request) and after a success.
 *
 * Errors: `receipt_already_used` (409) under the receipt; 422 under the fields; anything else in a note.
 * `overpayment: true` is reported to the parent, which shows the credit notice.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { financeKeys, recordPayment, type OfficeDetail, type PaymentResult } from '@/api/finance'
import { createIdempotencyKey } from '@/api/idempotency'
import { isApiError } from '@/api/errors'
import { NAV_BADGES_KEY } from '@/composables/useNavBadges'
import { useToastStore } from '@/stores/toast'
import { errorMessage, fieldErrors } from '@/lib/errorMessage'
import { toLatinDigits } from '@/lib/digits'
import { formatMoney } from '@/lib/format'
import { MAX_AMOUNT, amountPlaceholder } from '@/lib/money'
import AppButton from '@/components/ui/AppButton.vue'
import FormField from '@/components/ui/FormField.vue'
import TextInput from '@/components/ui/TextInput.vue'
import MoneyInput from '@/components/ui/MoneyInput.vue'
import NoteBox from '@/components/ui/NoteBox.vue'

const props = defineProps<{ office: OfficeDetail }>()
const emit = defineEmits<{ recorded: [result: PaymentResult] }>()
const { t } = useI18n()
const queryClient = useQueryClient()
const toast = useToastStore()

const amount = ref<number | null>(null)
const receipt = ref('')
const errors = ref<Record<string, string>>({})
const formError = ref<string | null>(null)
const idempotency = createIdempotencyKey()

// A different amount or receipt is a different request: it gets a new key.
watch([amount, receipt], () => idempotency.reset())
watch(
  () => props.office.id,
  () => {
    amount.value = null
    receipt.value = ''
    errors.value = {}
    formError.value = null
    idempotency.reset()
  },
)

const cleanReceipt = computed(() => toLatinDigits(receipt.value).trim().toUpperCase())

const mutation = useMutation({
  mutationFn: () =>
    recordPayment(
      props.office.id,
      { amount: amount.value!, receipt_no: cleanReceipt.value },
      idempotency.current(),
    ),
  onSuccess: async (result) => {
    idempotency.reset()
    toast.success(
      t('finance.payment.done', {
        amount: formatMoney(-result.entry.amount),
        office: props.office.name,
      }),
    )
    amount.value = null
    receipt.value = ''
    emit('recorded', result)
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: financeKeys.all }),
      queryClient.invalidateQueries({ queryKey: NAV_BADGES_KEY }),
    ])
  },
  onError: (e) => {
    const fields = fieldErrors(e)
    if (isApiError(e) && e.isConflict && e.field === 'receipt_no') {
      fields.receipt_no = errorMessage(e)
    }
    errors.value = fields
    formError.value = Object.keys(fields).length ? null : errorMessage(e)
  },
})

function submit() {
  if (mutation.isPending.value) return // a double click reuses the running request
  const e: Record<string, string> = {}
  if (amount.value === null || amount.value <= 0) e.amount = t('finance.payment.amountRequired')
  else if (amount.value > MAX_AMOUNT) e.amount = t('finance.payment.amountTooLarge')
  if (!cleanReceipt.value) e.receipt_no = t('finance.payment.receiptRequired')
  errors.value = e
  formError.value = null
  if (Object.keys(e).length === 0) mutation.mutate()
}
</script>

<template>
  <form
    class="flex flex-col gap-3.5 rounded-xl bg-mist-2 p-4"
    novalidate
    :aria-labelledby="`payment-title-${office.id}`"
    @submit.prevent="submit"
  >
    <h3 :id="`payment-title-${office.id}`" class="type-section-title text-primary">
      {{ t('finance.payment.title') }}
    </h3>
    <div class="grid gap-3 sm:grid-cols-2">
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="t('finance.payment.amount')"
        :error="errors.amount"
      >
        <MoneyInput
          :id="id"
          v-model="amount"
          :invalid="invalid"
          :aria-describedby="describedBy"
          :placeholder="amountPlaceholder(office.balance)"
        />
      </FormField>
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="t('finance.payment.receipt')"
        :error="errors.receipt_no"
      >
        <TextInput
          :id="id"
          v-model="receipt"
          ltr
          mono
          :placeholder="t('finance.payment.receiptPlaceholder')"
          :invalid="invalid"
          :aria-describedby="describedBy"
          maxlength="50"
          autocomplete="off"
        />
      </FormField>
    </div>
    <NoteBox v-if="formError" tone="err" live>{{ formError }}</NoteBox>
    <AppButton type="submit" block :loading="mutation.isPending.value">
      {{ t('finance.payment.submit') }}
    </AppButton>
  </form>
</template>
