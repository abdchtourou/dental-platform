<script setup lang="ts">
/**
 * New batch, 3 steps (Figma frames 21–24 and 29, PRD 02-BAT):
 * 1. university (only those with tiers) and tier; 2. quantity 1–10,000; 3. server preview (serial range,
 * total value, prefix-lock / large-batch / paused warnings) and a mandatory confirmation before «توليد».
 * Creation sends one Idempotency-Key per submission: retries and double clicks reuse it; it changes only
 * when the inputs change or after a success.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { catalogKeys, listTiers, listUniversities } from '@/api/catalog'
import { createBatch, previewBatch, type BatchInput } from '@/api/batches'
import { createIdempotencyKey } from '@/api/idempotency'
import { parseWholeNumber } from '@/lib/digits'
import { formatMoney, formatNumber } from '@/lib/format'
import { errorMessage } from '@/lib/errorMessage'
import { useToastStore } from '@/stores/toast'
import { NAV_BADGES_KEY } from '@/composables/useNavBadges'
import AppWizard from '@/components/ui/AppWizard.vue'
import FormField from '@/components/ui/FormField.vue'
import SelectInput from '@/components/ui/SelectInput.vue'
import TextInput from '@/components/ui/TextInput.vue'
import CheckboxCard from '@/components/ui/CheckboxCard.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import LoadingState from '@/components/ui/LoadingState.vue'
import { Lock, QrCode } from 'lucide-vue-next'

const props = defineProps<{ presetUniversityId: number | null }>()
const emit = defineEmits<{ created: [id: number] }>()
const open = defineModel<boolean>('open', { required: true })
const { t } = useI18n()
const queryClient = useQueryClient()
const toast = useToastStore()

const step = ref(0)
const universityId = ref<string | undefined>()
const tierId = ref<string | undefined>()
const quantityText = ref('')
const confirmed = ref(false)
const formError = ref<string | null>(null)
const idempotency = createIdempotencyKey()

watch(open, (v) => {
  if (!v) return
  step.value = 0
  universityId.value = props.presetUniversityId ? String(props.presetUniversityId) : undefined
  tierId.value = undefined
  quantityText.value = ''
  confirmed.value = false
  formError.value = null
  idempotency.reset()
})

const universities = useQuery({
  queryKey: catalogKeys.allUniversities,
  queryFn: () => listUniversities(1, 100),
  enabled: open,
})
const universityOptions = computed(() =>
  (universities.data.value?.data ?? [])
    .filter((u) => u.counts.tiers > 0)
    .map((u) => ({ value: String(u.id), label: u.name })),
)
const tiers = useQuery({
  queryKey: computed(() => catalogKeys.tiers(Number(universityId.value))),
  queryFn: () => listTiers(Number(universityId.value)),
  enabled: computed(() => open.value && !!universityId.value),
})
const tierOptions = computed(() =>
  (tiers.data.value ?? []).map((tier) => ({
    value: String(tier.id),
    label: t('wizard.tierOption', { name: tier.name, price: formatMoney(tier.price) }),
  })),
)
const tier = computed(() => tiers.data.value?.find((x) => String(x.id) === tierId.value) ?? null)

watch(universityId, () => {
  if (!tiers.data.value?.some((x) => String(x.id) === tierId.value)) tierId.value = undefined
})

const quantity = computed(() => parseWholeNumber(quantityText.value))
const quantityValid = computed(
  () => quantity.value !== null && quantity.value >= 1 && quantity.value <= 10000,
)

const input = computed<BatchInput | null>(() =>
  universityId.value && tierId.value && quantityValid.value
    ? {
        university_id: Number(universityId.value),
        tier_id: Number(tierId.value),
        quantity: quantity.value!,
      }
    : null,
)
// New inputs = a new submission: new key, and the confirmation must be given again.
watch(input, () => {
  idempotency.reset()
  confirmed.value = false
})

const preview = useQuery({
  queryKey: computed(() => ['batches', 'preview', input.value] as const),
  queryFn: () => previewBatch(input.value!),
  enabled: computed(() => open.value && step.value === 2 && input.value !== null),
  staleTime: 0,
  gcTime: 0,
  retry: false,
})

const warnings = computed(() => new Set(preview.data.value?.warnings.map((w) => w.code) ?? []))

const mutation = useMutation({
  mutationFn: () => createBatch(input.value!, idempotency.current()),
  onSuccess: async (batch) => {
    idempotency.reset()
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: ['batches'] }),
      queryClient.invalidateQueries({ queryKey: ['universities'] }),
      queryClient.invalidateQueries({ queryKey: NAV_BADGES_KEY }),
    ])
    toast.success(
      t(batch.stage === 'pending_approval' ? 'wizard.createdPending' : 'wizard.created', {
        code: batch.code,
      }),
    )
    open.value = false
    emit('created', batch.id)
  },
  onError: (e) => {
    // The key is kept: retrying the same submission must not create a second batch.
    formError.value = errorMessage(e)
  },
})

const steps = computed(() => [
  { title: t('wizard.steps.pick') },
  { title: t('wizard.steps.quantity') },
  { title: t('wizard.steps.review') },
])
const canNext = computed(() => {
  if (step.value === 0) return !!universityId.value && !!tierId.value
  if (step.value === 1) return quantityValid.value
  return !!preview.data.value && confirmed.value && !mutation.isPending.value
})

function finish() {
  formError.value = null
  if (input.value) mutation.mutate()
}
</script>

<template>
  <AppWizard
    v-model:open="open"
    v-model:step="step"
    :title="t('wizard.title')"
    :steps="steps"
    :finish-label="t('wizard.generate')"
    :can-next="canNext"
    :busy="mutation.isPending.value"
    @finish="finish"
  >
    <template v-if="step === 0">
      <NoteBox v-if="universities.isSuccess.value && universityOptions.length === 0" tone="warn">
        {{ t('wizard.noUniversities') }}
      </NoteBox>
      <FormField
        v-slot="{ id, describedBy }"
        :label="t('wizard.university')"
        :hint="t('wizard.universityHint')"
      >
        <SelectInput
          :id="id"
          v-model="universityId"
          :options="universityOptions"
          :aria-describedby="describedBy"
        />
      </FormField>
      <FormField v-slot="{ id }" :label="t('wizard.tier')">
        <SelectInput :id="id" v-model="tierId" :options="tierOptions" :disabled="!universityId" />
      </FormField>
    </template>

    <template v-else-if="step === 1">
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="t('wizard.quantity')"
        :hint="t('wizard.quantityHint')"
        :error="quantityText && !quantityValid ? t('wizard.quantityInvalid') : null"
      >
        <TextInput
          :id="id"
          v-model="quantityText"
          inputmode="numeric"
          :invalid="invalid"
          :aria-describedby="describedBy"
          autocomplete="off"
        />
      </FormField>
      <NoteBox tone="info">
        <span class="flex items-start gap-2.5">
          <QrCode :size="20" :stroke-width="1.8" class="mt-px shrink-0" aria-hidden="true" />
          {{ t('wizard.cardInfo', { days: formatNumber(tier?.validity_days ?? 0) }) }}
        </span>
      </NoteBox>
    </template>

    <template v-else>
      <LoadingState v-if="preview.isPending.value" bare :label="t('wizard.previewLoading')" />
      <NoteBox v-else-if="preview.error.value" tone="err" live>{{
        errorMessage(preview.error.value)
      }}</NoteBox>
      <template v-else-if="preview.data.value">
        <dl
          class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 rounded-md bg-mist-2 px-4 py-3.5"
          :aria-label="t('wizard.summaryLabel')"
        >
          <dt class="type-supporting text-muted">{{ t('wizard.summary.university') }}</dt>
          <dd class="text-end type-label text-primary">{{ preview.data.value.university.name }}</dd>
          <dt class="type-supporting text-muted">{{ t('wizard.summary.tier') }}</dt>
          <dd class="text-end type-label text-primary">{{ preview.data.value.tier.name }}</dd>
          <dt class="type-supporting text-muted">{{ t('wizard.summary.quantity') }}</dt>
          <dd class="text-end type-label text-primary">
            {{ t('wizard.cards', { count: formatNumber(preview.data.value.quantity) }) }}
          </dd>
          <dt class="type-supporting text-muted">{{ t('wizard.summary.range') }}</dt>
          <dd class="text-end type-mono-strong text-primary" dir="ltr">
            <span class="inline-block"
              >{{ preview.data.value.serial_from }} → {{ preview.data.value.serial_to }}</span
            >
          </dd>
          <dt class="type-supporting text-muted">{{ t('wizard.summary.total') }}</dt>
          <dd class="text-end type-label text-primary">
            {{ formatMoney(preview.data.value.total_value) }}
          </dd>
        </dl>
        <NoteBox v-if="warnings.has('prefix_will_lock')" tone="warn">
          <span class="flex items-start gap-2.5">
            <Lock :size="20" :stroke-width="1.8" class="mt-px shrink-0" aria-hidden="true" />
            {{
              t('wizard.prefixLock', {
                university: preview.data.value.university.name,
                prefix: preview.data.value.university.prefix,
              })
            }}
          </span>
        </NoteBox>
        <NoteBox v-if="warnings.has('requires_approval')" tone="warn">{{
          t('wizard.requiresApproval')
        }}</NoteBox>
        <NoteBox v-if="warnings.has('activation_paused')" tone="warn">{{
          t('wizard.activationPaused')
        }}</NoteBox>
        <CheckboxCard v-model="confirmed" :title="t('wizard.confirm')" />
      </template>
      <NoteBox v-if="formError" tone="err" live>{{ formError }}</NoteBox>
    </template>
  </AppWizard>
</template>
