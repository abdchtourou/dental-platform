<script setup lang="ts">
/**
 * Batch drawer (Figma frames 25–28 and 30, PRD 05–08-BAT): stage pill, the 4-stage indicator, quantity,
 * serial range, office, activated x of y, and the action of the current stage:
 *   pending_approval → approve (four-eyes: not by the creator)     [not drawn]
 *   generating       → auto-refresh; super admin may retry          [not drawn]
 *   generated        → export, the one irreversible step (frame 25), then the one-time link [not drawn]
 *   printed          → deliver to an office of the same university (frames 26, 30)
 *   delivered        → information; disable (frame 27)
 *   disabled         → information only (frame 28)
 * Disabling needs a confirmation and sends confirm: true. The export link lives only in this component's
 * state: it is opened directly by the browser, never fetched, cached, stored or logged.
 */
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import {
  approveBatch,
  batchKeys,
  deliverBatch,
  disableBatch,
  exportBatch,
  getBatch,
  retryGeneration,
  type DisableResult,
} from '@/api/batches'
import { catalogKeys, getUniversity, listOffices, listTiers } from '@/api/catalog'
import { isApiError } from '@/api/errors'
import { useSessionStore } from '@/stores/session'
import { useToastStore } from '@/stores/toast'
import { NAV_BADGES_KEY } from '@/composables/useNavBadges'
import { useCountdown, formatClock } from '@/composables/useCountdown'
import { batchStep, canDisableStage } from '@/lib/batch'
import { formatMoney, formatNumber, formatTime } from '@/lib/format'
import { errorMessage } from '@/lib/errorMessage'
import { formatSignedMoney } from '@/lib/money'
import type { RouteLocationRaw } from 'vue-router'
import AppDrawer from '@/components/ui/AppDrawer.vue'
import AppButton from '@/components/ui/AppButton.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import FormField from '@/components/ui/FormField.vue'
import SelectInput from '@/components/ui/SelectInput.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import LoadingState from '@/components/ui/LoadingState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import BatchSteps from '@/components/domain/BatchSteps.vue'
import BatchStagePill from '@/components/domain/BatchStagePill.vue'
import AddOfficeModal from '@/views/universities/AddOfficeModal.vue'
import IconCheck from '@/assets/figma/check.svg?component'
import { Building2, Package, Printer } from 'lucide-vue-next'

const props = defineProps<{ id: number }>()
const open = defineModel<boolean>('open', { required: true })
const { t } = useI18n()
const queryClient = useQueryClient()
const session = useSessionStore()
const toast = useToastStore()

const query = useQuery({
  queryKey: computed(() => batchKeys.detail(props.id)),
  queryFn: () => getBatch(props.id),
  // While cards are being generated the drawer refreshes itself.
  refetchInterval: (q) => (q.state.data?.stage === 'generating' ? 3000 : false),
})
const batch = computed(() => query.data.value)
const notFound = computed(() => isApiError(query.error.value) && query.error.value.status === 404)
const universityId = computed(() => batch.value?.university.id ?? 0)

const actionError = ref<string | null>(null)
const disableHint = ref<Pick<DisableResult, 'unactivated_cards' | 'suggested_adjustment'> | null>(
  null,
)
const officeName = ref('')
const disabledOfficeId = ref<number | null>(null)

async function refresh() {
  await Promise.all([
    queryClient.invalidateQueries({ queryKey: ['batches'] }),
    queryClient.invalidateQueries({ queryKey: ['universities'] }),
    queryClient.invalidateQueries({ queryKey: NAV_BADGES_KEY }),
  ])
}

// ---- approve (four-eyes) ----------------------------------------------------------
const isCreator = computed(
  () => !!batch.value?.created_by && batch.value.created_by.id === session.admin?.id,
)
const approve = useMutation({
  mutationFn: () => approveBatch(props.id),
  onSuccess: async () => {
    toast.success(t('drawer.pending.approved'))
    await refresh()
  },
  onError: (e) => (actionError.value = errorMessage(e)),
})

// ---- retry generation (super admin) ----------------------------------------------
const retry = useMutation({
  mutationFn: () => retryGeneration(props.id),
  onSuccess: async () => {
    toast.success(t('drawer.generating.retried'))
    await refresh()
  },
  onError: (e) => (actionError.value = errorMessage(e)),
})

// ---- export: the one irreversible step ---------------------------------------------
// The link is kept in this plain ref only (not in the query cache) and dropped when the drawer closes.
const exportLink = ref<string | null>(null)
const exportExpiresAt = ref<string | null>(null)
const downloadClicked = ref(false)
const exporting = ref(false)
const linkTimer = useCountdown()

async function runExport() {
  actionError.value = null
  exporting.value = true
  try {
    const result = await exportBatch(props.id, 'CSV')
    exportLink.value = result.download_url
    exportExpiresAt.value = result.expires_at
    linkTimer.start(Math.max(0, (new Date(result.expires_at).getTime() - Date.now()) / 1000))
    queryClient.setQueryData(batchKeys.detail(props.id), result.batch)
    await refresh()
  } catch (e) {
    actionError.value = errorMessage(e)
  } finally {
    exporting.value = false
  }
}

function forgetLink() {
  exportLink.value = null
  exportExpiresAt.value = null
  downloadClicked.value = false
  linkTimer.reset()
}
watch(open, (v) => {
  if (!v) forgetLink()
})
watch(
  () => props.id,
  () => {
    forgetLink()
    actionError.value = null
    disableHint.value = null
  },
)
onBeforeUnmount(forgetLink)

// ---- deliver ---------------------------------------------------------------------------
const offices = useQuery({
  queryKey: computed(() => catalogKeys.offices(universityId.value)),
  queryFn: () => listOffices(universityId.value),
  enabled: computed(() => batch.value?.stage === 'printed'),
})
const tiers = useQuery({
  queryKey: computed(() => catalogKeys.tiers(universityId.value)),
  queryFn: () => listTiers(universityId.value),
  enabled: computed(() => batch.value?.stage === 'printed'),
})
const officeId = ref<string | undefined>()
watch(
  () => offices.data.value,
  (list) => {
    if (list && !list.some((o) => String(o.id) === officeId.value))
      officeId.value = list[0] ? String(list[0].id) : undefined
  },
  { immediate: true },
)
const officeOptions = computed(() =>
  (offices.data.value ?? []).map((o) => ({
    value: String(o.id),
    label: t('drawer.deliver.officeOption', {
      name: o.name,
      deal: t(`offices.deal.${o.deal_type}`),
    }),
  })),
)
const selectedOffice = computed(
  () => offices.data.value?.find((o) => String(o.id) === officeId.value) ?? null,
)
const prepaidAmount = computed(() => {
  const tier = tiers.data.value?.find((x) => x.id === batch.value?.tier.id)
  if (!tier || !batch.value || selectedOffice.value?.deal_type !== 'prepaid') return null
  return batch.value.quantity * (tier.price - tier.office_commission)
})
const deliver = useMutation({
  mutationFn: () => deliverBatch(props.id, Number(officeId.value)),
  onSuccess: async (b) => {
    toast.success(t('drawer.deliver.done', { office: b.office?.name ?? '' }))
    queryClient.setQueryData(batchKeys.detail(props.id), b)
    await refresh()
  },
  onError: (e) => (actionError.value = errorMessage(e)),
})
function runDeliver() {
  actionError.value = null
  if (!officeId.value) actionError.value = t('drawer.deliver.officeRequired')
  else deliver.mutate()
}

const officeModal = ref(false)
const university = useQuery({
  queryKey: computed(() => catalogKeys.university(universityId.value)),
  queryFn: () => getUniversity(universityId.value),
  enabled: computed(
    () =>
      officeModal.value || (batch.value?.stage === 'printed' && offices.data.value?.length === 0),
  ),
})

// ---- disable -----------------------------------------------------------------------------
const confirmDisable = ref(false)
const disable = useMutation({
  mutationFn: () => disableBatch(props.id),
  onSuccess: async (result) => {
    confirmDisable.value = false
    officeName.value = result.office?.name ?? ''
    disabledOfficeId.value = result.office?.id ?? null
    disableHint.value =
      result.unactivated_cards !== undefined
        ? {
            unactivated_cards: result.unactivated_cards,
            suggested_adjustment: result.suggested_adjustment,
          }
        : null
    toast.success(t('drawer.disable.done'))
    const { unactivated_cards: _u, suggested_adjustment: _s, ...detail } = result
    queryClient.setQueryData(batchKeys.detail(props.id), detail)
    await refresh()
  },
})

/** Link to the office's adjustment form, prefilled (only for roles that may adjust). */
const adjustLink = computed<RouteLocationRaw | null>(() => {
  const hint = disableHint.value
  if (!hint?.suggested_adjustment || !disabledOfficeId.value || !session.can('offices.adjust'))
    return null
  const code = batch.value?.code ?? ''
  return {
    name: 'offices',
    params: { id: disabledOfficeId.value },
    query: {
      adjust: String(hint.suggested_adjustment),
      reason: t('finance.adjust.fromBatch', {
        code,
        count: formatNumber(hint.unactivated_cards ?? 0),
      }),
      ref: code,
    },
  }
})

const showDisable = computed(
  () => !!batch.value && canDisableStage(batch.value.stage) && session.can('batches.deliver'),
)
const showActivated = computed(
  () => batch.value?.stage === 'delivered' || batch.value?.stage === 'disabled',
)
</script>

<template>
  <AppDrawer v-model:open="open" :title="t('drawer.title')">
    <template #title>
      {{ t('drawer.title') }}
      <span v-if="batch" class="type-mono-strong font-bold" dir="ltr">{{ batch.code }}</span>
    </template>

    <LoadingState v-if="query.isPending.value" bare />
    <NoteBox v-else-if="notFound" tone="warn">{{ t('drawer.notFound') }}</NoteBox>
    <ErrorState
      v-else-if="query.error.value || !batch"
      :error="query.error.value"
      @retry="query.refetch()"
    />
    <template v-else>
      <div class="flex flex-wrap items-center gap-3">
        <BatchStagePill :stage="batch.stage" />
        <span class="type-supporting text-muted">
          {{ t('drawer.meta', { university: batch.university.name, tier: batch.tier.name }) }}
        </span>
      </div>
      <BatchSteps :current="batchStep(batch.stage)" />

      <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2">
        <dt class="type-supporting text-muted">{{ t('drawer.fields.quantity') }}</dt>
        <dd class="text-end type-label text-primary">
          {{ t('wizard.cards', { count: formatNumber(batch.quantity) }) }}
        </dd>
        <dt class="type-supporting text-muted">{{ t('drawer.fields.range') }}</dt>
        <dd class="text-end type-mono-strong text-primary">
          <span dir="ltr" class="inline-block"
            >{{ batch.serial_from }} → {{ batch.serial_to }}</span
          >
        </dd>
        <dt class="type-supporting text-muted">{{ t('drawer.fields.office') }}</dt>
        <dd class="text-end type-label text-primary">{{ batch.office?.name ?? '—' }}</dd>
        <template v-if="showActivated">
          <dt class="type-supporting text-muted">{{ t('drawer.fields.activated') }}</dt>
          <dd class="text-end type-label text-primary">
            {{
              t('batches.activatedOf', {
                count: formatNumber(batch.activated.count),
                total: formatNumber(batch.activated.total),
              })
            }}
          </dd>
        </template>
        <template v-if="batch.stage === 'pending_approval' && batch.created_by">
          <dt class="type-supporting text-muted">{{ t('drawer.fields.createdBy') }}</dt>
          <dd class="text-end type-label text-primary">{{ batch.created_by.full_name }}</dd>
        </template>
      </dl>

      <!-- pending approval (not drawn) -->
      <template v-if="batch.stage === 'pending_approval'">
        <NoteBox tone="warn">{{ t('drawer.pending.body') }}</NoteBox>
        <NoteBox v-if="isCreator && session.can('batches.approve')" tone="info">{{
          t('drawer.pending.self')
        }}</NoteBox>
      </template>

      <!-- generating (not drawn) -->
      <template v-else-if="batch.stage === 'generating'">
        <LoadingState bare :label="t('drawer.generating.body')" />
        <p v-if="session.can('batches.create')" class="type-meta text-muted">
          {{ t('drawer.generating.retryHint') }}
        </p>
      </template>

      <!-- generated → export (frame 25), then the one-time link (not drawn) -->
      <template v-else-if="batch.stage === 'generated' && session.can('batches.create')">
        <h2 class="type-section-title text-primary">{{ t('drawer.export.step') }}</h2>
        <FormField v-slot="{ id: fieldId }" :label="t('drawer.export.format')">
          <SelectInput
            :id="fieldId"
            model-value="CSV"
            :options="[{ value: 'CSV', label: t('drawer.export.csv') }]"
          />
        </FormField>
        <NoteBox tone="warn">{{ t('drawer.export.warning') }}</NoteBox>
      </template>
      <template v-if="exportLink && batch.stage === 'printed'">
        <section class="flex flex-col gap-3 rounded-md border border-soft p-4" aria-live="polite">
          <h2 class="type-section-title text-primary">{{ t('drawer.exportResult.title') }}</h2>
          <p class="type-supporting text-secondary">
            {{ t('drawer.exportResult.body', { time: formatTime(exportExpiresAt) }) }}
          </p>
          <template v-if="linkTimer.active.value">
            <!-- A plain link: the browser downloads it itself, no script ever reads the file or the URL. -->
            <a
              v-if="!downloadClicked"
              :href="exportLink"
              rel="noopener noreferrer"
              class="focus-ring inline-flex h-11 items-center justify-center gap-1.5 rounded-md border border-brand bg-brand px-5 type-button text-on-brand hover:brightness-110"
              @click="downloadClicked = true"
            >
              {{ t('drawer.exportResult.download') }}
            </a>
            <NoteBox v-else tone="ok">{{ t('drawer.exportResult.clicked') }}</NoteBox>
            <p v-if="!downloadClicked" class="type-meta text-muted" aria-live="off">
              {{
                t('drawer.exportResult.remaining', { time: formatClock(linkTimer.remaining.value) })
              }}
              ·
              {{ t('drawer.exportResult.keep') }}
            </p>
          </template>
          <NoteBox v-else tone="warn">{{ t('drawer.exportResult.expired') }}</NoteBox>
          <NoteBox tone="err">{{ t('drawer.exportResult.failure') }}</NoteBox>
        </section>
      </template>

      <!-- printed → deliver (frames 26, 30) -->
      <template v-if="batch.stage === 'printed' && session.can('batches.deliver')">
        <h2 class="type-section-title text-primary">{{ t('drawer.deliver.step') }}</h2>
        <LoadingState v-if="offices.isPending.value" bare />
        <NoteBox v-else-if="(offices.data.value ?? []).length === 0" tone="warn">
          <span class="flex items-start gap-2.5">
            <Building2 :size="20" :stroke-width="1.8" class="mt-px shrink-0" aria-hidden="true" />
            {{ t('drawer.deliver.noOffice', { university: batch.university.name }) }}
          </span>
        </NoteBox>
        <template v-else>
          <FormField v-slot="{ id: fieldId }" :label="t('drawer.deliver.office')">
            <SelectInput :id="fieldId" v-model="officeId" :options="officeOptions" />
          </FormField>
          <NoteBox v-if="prepaidAmount !== null" tone="info">
            {{ t('drawer.deliver.prepaid', { amount: formatMoney(prepaidAmount) }) }}
          </NoteBox>
        </template>
      </template>

      <!-- delivered (frame 27) -->
      <NoteBox v-if="batch.stage === 'delivered'" tone="ok">
        <span class="flex items-start gap-2.5">
          <FigmaIcon :icon="IconCheck" class="mt-0.5 size-[17px]" />
          {{
            t('drawer.delivered', {
              office: batch.office?.name ?? '',
              university: batch.university.name,
            })
          }}
        </span>
      </NoteBox>

      <!-- after disabling a delivered prepaid batch: information only -->
      <NoteBox v-if="disableHint" tone="info" :title="t('drawer.disable.adjustmentTitle')" live>
        {{
          t('drawer.disable.adjustment', {
            count: formatNumber(disableHint.unactivated_cards ?? 0),
            office: officeName,
            amount: formatSignedMoney(disableHint.suggested_adjustment ?? 0),
          })
        }}
        <!-- Opens the office's adjustment form prefilled; the admin still reviews and confirms. -->
        <div v-if="adjustLink" class="mt-2.5">
          <AppButton variant="secondary" size="sm" :to="adjustLink">
            {{ t('drawer.disable.openAdjustment') }}
          </AppButton>
        </div>
      </NoteBox>

      <NoteBox v-if="actionError" tone="err" live>{{ actionError }}</NoteBox>

      <div
        v-if="showDisable && batch.stage !== 'delivered'"
        class="mt-auto flex flex-col items-start gap-2 border-t border-soft pt-4"
      >
        <p class="type-meta text-muted">{{ t('drawer.disable.hint') }}</p>
        <AppButton variant="danger-soft" size="sm" @click="confirmDisable = true">
          {{ t('drawer.disable.button') }}
        </AppButton>
      </div>
    </template>

    <template v-if="batch" #footer>
      <template v-if="batch.stage === 'pending_approval' && session.can('batches.approve')">
        <AppButton variant="secondary" @click="open = false">{{ t('drawer.later') }}</AppButton>
        <AppButton
          :disabled="isCreator"
          :loading="approve.isPending.value"
          @click="approve.mutate()"
        >
          {{ t('drawer.pending.approve') }}
        </AppButton>
      </template>
      <template v-else-if="batch.stage === 'generating' && session.can('batches.create')">
        <AppButton variant="secondary" @click="open = false">{{ t('drawer.close') }}</AppButton>
        <AppButton :loading="retry.isPending.value" @click="retry.mutate()">
          {{ t('drawer.generating.retry') }}
        </AppButton>
      </template>
      <template v-else-if="batch.stage === 'generated' && session.can('batches.create')">
        <AppButton variant="secondary" :disabled="exporting" @click="open = false">{{
          t('drawer.later')
        }}</AppButton>
        <AppButton :loading="exporting" @click="runExport">
          <template #icon><Printer :size="18" :stroke-width="1.8" aria-hidden="true" /></template>
          {{ t('drawer.export.button') }}
        </AppButton>
      </template>
      <template v-else-if="batch.stage === 'printed' && session.can('batches.deliver')">
        <AppButton variant="secondary" @click="open = false">
          {{ (offices.data.value ?? []).length === 0 ? t('drawer.close') : t('drawer.later') }}
        </AppButton>
        <AppButton
          v-if="(offices.data.value ?? []).length === 0 && session.can('catalog.manage')"
          :disabled="offices.isPending.value"
          @click="officeModal = true"
        >
          {{ t('drawer.deliver.addOffice') }}
        </AppButton>
        <AppButton
          v-else-if="(offices.data.value ?? []).length > 0"
          :loading="deliver.isPending.value"
          @click="runDeliver"
        >
          <template #icon><Package :size="18" :stroke-width="1.8" aria-hidden="true" /></template>
          {{ t('drawer.deliver.button') }}
        </AppButton>
      </template>
      <template v-else-if="batch.stage === 'delivered' && showDisable">
        <AppButton variant="secondary" @click="open = false">{{ t('drawer.close') }}</AppButton>
        <AppButton variant="danger-soft" @click="confirmDisable = true">{{
          t('drawer.disable.button')
        }}</AppButton>
      </template>
      <AppButton v-else variant="secondary" @click="open = false">{{
        t('drawer.close')
      }}</AppButton>
    </template>
  </AppDrawer>

  <ConfirmDialog
    v-if="batch"
    v-model:open="confirmDisable"
    :title="t('drawer.disable.title', { code: batch.code })"
    :confirm-label="t('drawer.disable.confirm')"
    :busy="disable.isPending.value"
    :error="disable.error.value"
    @confirm="disable.mutate()"
  >
    {{ t('drawer.disable.body') }}
  </ConfirmDialog>

  <AddOfficeModal
    v-if="university.data.value"
    v-model:open="officeModal"
    :university="university.data.value"
  />
</template>
