<script setup lang="ts">
/**
 * Office statement (Figma frames 37–40): title «كشف حساب: …» with the balance pill (owed / nothing due /
 * credit), the summary (university, deal type, cards received, last settlement), the entries newest
 * first (paginated), the payment form (offices.collect) and the adjustment (offices.adjust).
 *
 * Sign convention: + the office owes more, − it owes less. Negative amounts (payments, reducing
 * adjustments) are shown with «−» in the success color, as in the frames. The ledger is append-only:
 * no entry has an edit or delete action; a correction is a new adjustment.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { keepPreviousData, useQuery } from '@tanstack/vue-query'
import { Scale } from 'lucide-vue-next'
import { financeKeys, getLedger, type LedgerEntry, type PaymentResult } from '@/api/finance'
import { useSessionStore } from '@/stores/session'
import {
  arabicPlural,
  damascusDay,
  formatMoney,
  formatNumber,
  formatNumericDate,
} from '@/lib/format'
import { balanceState, formatSignedMoney, ledgerTone } from '@/lib/money'
import AppPill from '@/components/ui/AppPill.vue'
import AppButton from '@/components/ui/AppButton.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import DataTable, { type Column } from '@/components/ui/DataTable.vue'
import LoadingState from '@/components/ui/LoadingState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import PaymentForm from './PaymentForm.vue'
import AdjustmentModal, { type AdjustmentPrefill } from './AdjustmentModal.vue'

const props = defineProps<{ id: number; prefill?: AdjustmentPrefill | null }>()
const emit = defineEmits<{ prefillUsed: [] }>()
const { t, te } = useI18n()
const session = useSessionStore()

const page = ref(1)
watch(
  () => props.id,
  () => {
    page.value = 1
    overpaid.value = null
  },
)

const query = useQuery({
  queryKey: computed(() => financeKeys.ledger(props.id, page.value)),
  queryFn: () => getLedger(props.id, page.value),
  placeholderData: keepPreviousData,
})
const office = computed(() => query.data.value?.office)
const state = computed(() => (office.value ? balanceState(office.value.balance) : 'clear'))

/** Credit after an overpayment (kept on screen until another office is opened). */
const overpaid = ref<number | null>(null)
function onRecorded(result: PaymentResult) {
  overpaid.value = result.overpayment ? -result.balance : null
}

const adjustOpen = ref(false)
watch(
  () => [props.prefill, office.value?.id] as const,
  ([prefill, officeId]) => {
    if (prefill && officeId === props.id && session.can('offices.adjust')) adjustOpen.value = true
  },
  { immediate: true },
)
watch(adjustOpen, (isOpen) => {
  if (!isOpen && props.prefill) emit('prefillUsed')
})

function daysLabel(n: number): string {
  const key = n === 0 ? 'zero' : arabicPlural(n)
  return t(`finance.days.${key}`, { n: formatNumber(n) })
}
const lastSettlement = computed(() => {
  const o = office.value
  if (!o?.last_settlement_at) return t('finance.statement.neverSettled')
  return daysLabel(o.days_since_settlement ?? 0)
})

const columns = computed<Column[]>(() => [
  { key: 'date', label: t('finance.statement.columns.date') },
  { key: 'label', label: t('finance.statement.columns.label') },
  { key: 'amount', label: t('finance.statement.columns.amount'), align: 'end' },
])

const today = computed(() => damascusDay(new Date()))
function entryDate(e: LedgerEntry) {
  return damascusDay(e.created_at) === today.value
    ? t('finance.statement.today')
    : formatNumericDate(e.created_at)
}
function typeLabel(e: LedgerEntry) {
  return te(`finance.statement.types.${e.type}`)
    ? t(`finance.statement.types.${e.type}`)
    : t('finance.statement.types.unknown', { type: e.type })
}
function entryRef(e: LedgerEntry) {
  return e.type === 'payment' ? e.receipt_no : e.ref
}
const rowKey = (e: LedgerEntry) => e.id
</script>

<template>
  <LoadingState
    v-if="query.isPending.value"
    class="rounded-xl border border-soft bg-surface shadow-card"
  />
  <ErrorState
    v-else-if="query.error.value && !office"
    :error="query.error.value"
    @retry="query.refetch()"
  />
  <section
    v-else-if="office"
    class="flex flex-col gap-4 rounded-xl border border-soft bg-surface p-5 shadow-card"
    :aria-labelledby="`statement-${office.id}`"
  >
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h2 :id="`statement-${office.id}`" class="type-section-title text-primary">
        {{ t('finance.statement.title', { name: office.name }) }}
      </h2>
      <div class="flex flex-wrap items-center gap-2" data-testid="balance-pill">
        <AppPill v-if="office.overdue" tone="err">{{ t('finance.overdue') }}</AppPill>
        <AppPill v-if="state === 'owed'" tone="err">
          {{ t('finance.statement.owed', { amount: formatMoney(office.balance) }) }}
        </AppPill>
        <AppPill v-else-if="state === 'credit'" tone="brand">
          {{ t('finance.statement.credit', { amount: formatMoney(-office.balance) }) }}
        </AppPill>
        <AppPill v-else tone="succ">{{ t('finance.statement.clear') }}</AppPill>
      </div>
    </div>

    <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2.5">
      <dt class="type-supporting text-muted">{{ t('finance.statement.fields.university') }}</dt>
      <dd class="text-end type-label text-primary">{{ office.university.name }}</dd>
      <dt class="type-supporting text-muted">{{ t('finance.statement.fields.deal') }}</dt>
      <dd class="text-end type-label text-primary">{{ t(`offices.deal.${office.deal_type}`) }}</dd>
      <dt class="type-supporting text-muted">{{ t('finance.statement.fields.cards') }}</dt>
      <dd class="text-end type-label text-primary">{{ formatNumber(office.cards_received) }}</dd>
      <dt class="type-supporting text-muted">{{ t('finance.statement.fields.lastSettlement') }}</dt>
      <dd class="text-end type-label text-primary">{{ lastSettlement }}</dd>
    </dl>

    <NoteBox v-if="office.overdue" tone="err">
      {{
        t('finance.statement.overdueNote', {
          days: daysLabel(office.days_since_settlement ?? 0),
          limit: formatNumber(office.overdue_after_days),
        })
      }}
    </NoteBox>
    <NoteBox
      v-if="overpaid !== null"
      tone="warn"
      :title="t('finance.payment.overpaymentTitle')"
      live
    >
      {{ t('finance.payment.overpayment', { amount: formatMoney(overpaid) }) }}
    </NoteBox>
    <NoteBox v-else-if="state === 'credit'" tone="info">
      {{ t('finance.statement.creditHint') }}
    </NoteBox>

    <p
      v-if="query.data.value && query.data.value.meta.total === 0"
      class="type-supporting text-muted"
    >
      {{ t('finance.statement.empty') }}
    </p>
    <DataTable
      v-else
      :columns="columns"
      :rows="query.data.value?.data ?? []"
      :row-key="rowKey"
      :caption="t('finance.statement.caption')"
      :loading="query.isFetching.value && !query.data.value"
      :error="query.error.value"
      :meta="query.data.value?.meta ?? null"
      :min-width="420"
      @page="page = $event"
      @retry="query.refetch()"
    >
      <template #cell-date="{ row }">
        <span class="type-label whitespace-nowrap text-primary">{{ entryDate(row) }}</span>
      </template>
      <template #cell-label="{ row }">
        <span class="flex flex-col gap-0.5">
          <span class="type-body text-secondary">
            {{ typeLabel(row)
            }}<template v-if="entryRef(row)">
              · <bdi dir="ltr" class="type-mono">{{ entryRef(row) }}</bdi></template
            >
          </span>
          <span v-if="row.note" class="type-meta break-words text-muted">{{ row.note }}</span>
          <span
            v-if="row.created_by && (row.type === 'payment' || row.type === 'adjustment')"
            class="type-meta text-muted"
          >
            {{ t('finance.statement.by', { name: row.created_by.full_name }) }}
          </span>
        </span>
      </template>
      <template #cell-amount="{ row }">
        <span
          :class="[
            'type-td whitespace-nowrap',
            ledgerTone(row.amount) === 'reduces' ? 'text-success' : 'text-primary',
          ]"
        >
          {{ formatSignedMoney(row.amount) }}
        </span>
      </template>
    </DataTable>

    <PaymentForm v-if="session.can('offices.collect')" :office="office" @recorded="onRecorded" />

    <div
      v-if="session.can('offices.adjust')"
      class="flex flex-wrap items-center justify-between gap-2"
    >
      <p class="type-meta text-muted">{{ t('finance.statement.appendOnly') }}</p>
      <AppButton variant="secondary" size="sm" @click="adjustOpen = true">
        <template #icon><Scale :size="16" :stroke-width="1.8" aria-hidden="true" /></template>
        {{ t('finance.adjust.open') }}
      </AppButton>
    </div>

    <AdjustmentModal
      v-if="session.can('offices.adjust')"
      v-model:open="adjustOpen"
      :office="office"
      :prefill="prefill ?? null"
    />
  </section>
</template>
