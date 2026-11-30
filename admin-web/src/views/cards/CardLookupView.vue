<script setup lang="ts">
/**
 * Card lookup (Figma frames 32–36, PRD M4): search by serial (typed, or scanned by a barcode reader that
 * types and presses Enter); the search lives in ?q= so a result can be shared. Shows only what the API
 * returns: no secret code exists in the response, and none is ever displayed, stored or logged.
 */
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useQuery } from '@tanstack/vue-query'
import { batchKeys, lookupCard, type CardStatus } from '@/api/batches'
import { isApiError } from '@/api/errors'
import { isValidSerial, canonicalSerial } from '@/lib/serial'
import { batchStep } from '@/lib/batch'
import { formatDateTime } from '@/lib/format'
import PageHeader from '@/components/ui/PageHeader.vue'
import SerialInput from '@/components/ui/SerialInput.vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppPill, { type PillTone } from '@/components/ui/AppPill.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import LoadingState from '@/components/ui/LoadingState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import BatchSteps from '@/components/domain/BatchSteps.vue'
import CardPreview from '@/components/domain/CardPreview.vue'
import IconSearch from '@/assets/figma/search.svg?component'

const route = useRoute()
const router = useRouter()
const { t } = useI18n()

const q = computed(() => (typeof route.query.q === 'string' ? route.query.q : ''))
const input = ref(q.value)
watch(q, (v) => (input.value = v))
const fieldError = ref<string | null>(null)

function search() {
  fieldError.value = null
  if (!isValidSerial(input.value)) {
    fieldError.value = `${t('cardLookup.hint')} ${t('cardLookup.example')}.`
    return
  }
  void router.replace({ query: { q: canonicalSerial(input.value) ?? input.value } })
}

const query = useQuery({
  queryKey: computed(() => batchKeys.card(q.value)),
  queryFn: () => lookupCard(q.value),
  enabled: computed(() => isValidSerial(q.value)),
  retry: false,
})
const notFound = computed(() => isApiError(query.error.value) && query.error.value.status === 404)
const card = computed(() => query.data.value)

const tone: Record<CardStatus, PillTone> = {
  consumed: 'succ',
  disabled: 'err',
  not_yet_delivered: 'warn',
  ready_to_activate: 'brand',
}
</script>

<template>
  <PageHeader :title="t('cardLookup.title')" :description="t('cardLookup.description')" />

  <form
    class="flex flex-col gap-3.5 rounded-xl border border-soft bg-surface p-5 shadow-card"
    role="search"
    novalidate
    @submit.prevent="search"
  >
    <label for="serial-search" class="sr-only">{{ t('cardLookup.label') }}</label>
    <div class="flex flex-wrap items-start gap-2.5">
      <div class="min-w-[200px] flex-1">
        <SerialInput
          id="serial-search"
          v-model="input"
          :invalid="!!fieldError"
          aria-describedby="serial-hint"
          @submit="search"
        />
      </div>
      <AppButton type="submit">
        <template #icon><FigmaIcon :icon="IconSearch" class="size-4" /></template>
        {{ t('cardLookup.search') }}
      </AppButton>
    </div>
    <p
      id="serial-hint"
      :class="['type-meta', fieldError ? 'text-error' : 'text-muted']"
      :role="fieldError ? 'alert' : undefined"
    >
      {{ t('cardLookup.hint') }}
      <span class="type-mono" dir="ltr">{{ t('cardLookup.example') }}</span>
    </p>
  </form>

  <template v-if="q">
    <LoadingState v-if="query.isFetching.value && !card" />
    <EmptyState v-else-if="notFound">
      {{ t('cardLookup.notFound') }}
      <span class="type-mono" dir="ltr">{{ t('cardLookup.example') }}</span
      >.
    </EmptyState>
    <ErrorState v-else-if="query.error.value" :error="query.error.value" @retry="query.refetch()" />
    <div
      v-else-if="card"
      class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.6fr)]"
    >
      <section
        class="flex flex-col gap-3.5 rounded-xl border border-soft bg-surface p-5 shadow-card"
      >
        <h2 class="type-section-title text-primary">{{ t('cardLookup.cardTitle') }}</h2>
        <CardPreview :serial="card.serial" />
        <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2">
          <dt class="type-supporting text-muted">{{ t('cardLookup.label') }}</dt>
          <dd class="text-end type-mono-strong text-primary">
            <span dir="ltr">{{ card.serial }}</span>
          </dd>
          <dt class="type-supporting text-muted">{{ t('cardLookup.visibleQr') }}</dt>
          <dd class="text-end type-label text-primary">{{ t('cardLookup.visibleQrValue') }}</dd>
          <dt class="type-supporting text-muted">{{ t('cardLookup.secret') }}</dt>
          <dd class="text-end type-label text-primary">{{ t('cardLookup.secretValue') }}</dd>
        </dl>
      </section>

      <section
        class="flex flex-col gap-3.5 rounded-xl border border-soft bg-surface p-5 shadow-card"
      >
        <div class="flex flex-wrap items-center gap-3">
          <h2 class="type-section-title text-primary">{{ t('cardLookup.statusTitle') }}</h2>
          <AppPill :tone="tone[card.status]">{{ t(`cardLookup.status.${card.status}`) }}</AppPill>
        </div>
        <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2">
          <dt class="type-supporting text-muted">{{ t('cardLookup.fields.university') }}</dt>
          <dd class="text-end type-label text-primary">{{ card.university.name }}</dd>
          <dt class="type-supporting text-muted">{{ t('cardLookup.fields.tier') }}</dt>
          <dd class="text-end type-label text-primary">{{ card.tier.name }}</dd>
          <dt class="type-supporting text-muted">{{ t('cardLookup.fields.batch') }}</dt>
          <dd class="text-end">
            <RouterLink
              :to="{ name: 'batches', params: { id: card.batch.id } }"
              class="focus-ring type-mono-strong text-brand-text underline"
              dir="ltr"
            >
              {{ card.batch.code }}
            </RouterLink>
          </dd>
          <dt class="type-supporting text-muted">{{ t('cardLookup.fields.office') }}</dt>
          <dd class="text-end type-label text-primary">{{ card.office?.name ?? '—' }}</dd>
          <template v-if="card.activation">
            <dt class="type-supporting text-muted">{{ t('cardLookup.fields.activatedBy') }}</dt>
            <dd class="text-end type-label text-primary">
              <RouterLink
                v-if="card.activation.student"
                :to="{ name: 'students', params: { id: card.activation.student.id } }"
                class="focus-ring text-brand-text underline"
              >
                {{ card.activation.student.full_name }}
              </RouterLink>
              <template v-else>—</template>
            </dd>
            <dt class="type-supporting text-muted">{{ t('cardLookup.fields.method') }}</dt>
            <dd class="text-end type-label text-primary">
              {{
                card.activation.method === 'manual'
                  ? t('cardLookup.methods.manual')
                  : t('cardLookup.methods.qr')
              }}
            </dd>
            <dt class="type-supporting text-muted">{{ t('cardLookup.fields.at') }}</dt>
            <dd class="text-end type-label text-primary">
              {{ formatDateTime(card.activation.at) }}
            </dd>
          </template>
        </dl>
        <BatchSteps :current="card.status === 'disabled' ? 0 : batchStep(card.batch.stage)" />
      </section>
    </div>
  </template>
</template>
