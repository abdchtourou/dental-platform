<script setup lang="ts">
/**
 * Home dashboard (Figma frames 01 and 02, PRD 01-HOME). One GET /admin/dashboard per view (with
 * ?university_id= for the journey card) plus the nav badges the shell already loads. Every role sees
 * the same numbers; buttons to pages the role can't open are omitted.
 *
 * - Four stat cards: activations this month, owed by offices (net as a smaller line), verified
 *   students, activation rate («—» when no card reached an office).
 * - University journey: the F1 JourneyStepper and journey logic, with the selector (k/7). The server
 *   picks the default university; the choice lives in ?university_id=. Completed: the green bar (02).
 * - «يحتاج إجراء»: one row per batch / report / office, counted rows for verifications and alerts
 *   (lib/dashboard needsActionRows), «لا شيء معلّق» when empty.
 * - «جاهزية الجامعات» (frame 02, design_questions #18) when the selected university is fully set up.
 * - Cards pipeline: generated → printed → at offices → activated.
 * Freshness: the query client marks the dashboard stale after any successful change (no polling).
 */
import { computed, type Component } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { keepPreviousData, useQuery } from '@tanstack/vue-query'
import { ArrowLeft, Check, Heart, Printer, Shield, Truck, UserCheck, Wallet } from 'lucide-vue-next'
import { dashboardKeys, getDashboard, type NeedsActionKey } from '@/api/admins'
import { useSessionStore } from '@/stores/session'
import { journeyNext, journeySteps } from '@/lib/journey'
import {
  activationRateLabel,
  needsActionRows,
  journeyTarget,
  owedDisplay,
  visibleNeedsAction,
} from '@/lib/dashboard'
import { formatMoney, formatNumber } from '@/lib/format'
import { MINUS } from '@/lib/money'
import PageHeader from '@/components/ui/PageHeader.vue'
import StatCard from '@/components/ui/StatCard.vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppPill from '@/components/ui/AppPill.vue'
import SelectInput from '@/components/ui/SelectInput.vue'
import LoadingState from '@/components/ui/LoadingState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import JourneyStepper from '@/components/domain/JourneyStepper.vue'
import UniversityStatusPill from '@/components/domain/UniversityStatusPill.vue'
import IconActivity from '@/assets/figma/stat-activity.svg?component'
import IconOwed from '@/assets/figma/stat-owed.svg?component'
import IconStudents from '@/assets/figma/stat-students.svg?component'
import IconRate from '@/assets/figma/stat-rate.svg?component'

const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const session = useSessionStore()

const universityParam = computed(() => {
  const n = Number(route.query.university_id)
  return Number.isInteger(n) && n > 0 ? n : null
})
const query = useQuery({
  queryKey: computed(() => dashboardKeys.view(universityParam.value)),
  queryFn: () => getDashboard(universityParam.value),
  placeholderData: keepPreviousData,
})
const d = computed(() => query.data.value)

// ---- stats ----------------------------------------------------------------------------------
const owed = computed(() => owedDisplay(d.value?.stats.owed_by_offices ?? 0))
const netLine = computed(() => {
  const net = d.value?.stats.net_office_balance ?? 0
  return net < 0 ? `${MINUS} ${formatMoney(-net)}` : formatMoney(net)
})

// ---- journey --------------------------------------------------------------------------------
const selected = computed(() => d.value?.journey.selected ?? null)
const universityId = computed<string | undefined>({
  get: () => (selected.value ? String(selected.value.university.id) : undefined),
  set: (value) => void router.replace({ query: { ...route.query, university_id: value } }),
})
const universityOptions = computed(() =>
  (d.value?.journey.universities ?? []).map((u) => ({
    value: String(u.id),
    label: t('home.journey.option', {
      name: u.name,
      progress: formatNumber(u.progress),
      total: formatNumber(u.total),
    }),
  })),
)
const steps = computed(() => (selected.value ? journeySteps(selected.value.journey) : []))
const next = computed(() => (selected.value ? journeyNext(selected.value.journey) : null))
const nextTarget = computed(() => {
  if (!next.value || !selected.value) return null
  const target = journeyTarget(next.value.key, selected.value.university.id)
  return target && session.can(target.permission) ? target : null
})
const complete = computed(() => !!selected.value && !selected.value.journey.next_step)

// ---- needs action ---------------------------------------------------------------------------
const icons: Record<NeedsActionKey, Component> = {
  pending_verifications: UserCheck,
  batches_to_export: Printer,
  batches_to_deliver: Truck,
  open_reports: Heart,
  open_fraud_alerts: Shield,
  overdue_offices: Wallet,
}
const needs = computed(() =>
  needsActionRows(d.value?.needs_action ?? [], (p) => session.can(p)).map((row) => ({
    ...row,
    icon: icons[row.key],
  })),
)
const needsTotal = computed(() =>
  visibleNeedsAction(d.value?.needs_action ?? []).reduce((sum, i) => sum + i.count, 0),
)

// ---- pipeline -------------------------------------------------------------------------------
const pipeline = computed(() => {
  const p = d.value?.cards_pipeline
  return [
    { key: 'generated', value: p?.generated ?? 0, tone: 'bg-neutral text-secondary' },
    { key: 'printed', value: p?.printed ?? 0, tone: 'bg-warning-surface text-warning' },
    { key: 'at_offices', value: p?.at_offices ?? 0, tone: 'bg-mist text-brand-text' },
    { key: 'activated', value: p?.activated ?? 0, tone: 'bg-success-surface text-success' },
  ]
})
</script>

<template>
  <PageHeader :title="t('home.title')" :description="t('home.subtitle')" />

  <LoadingState v-if="query.isPending.value" />
  <ErrorState
    v-else-if="query.error.value && !d"
    :error="query.error.value"
    @retry="query.refetch()"
  />
  <template v-else-if="d">
    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
      <StatCard
        :label="t('home.stats.activations')"
        :value="formatNumber(d.stats.activations_this_month)"
        :icon="IconActivity"
        data-testid="stat-activations"
      />
      <StatCard
        :label="t('home.stats.owed')"
        :value="owed.value"
        :unit="owed.unit"
        :icon="IconOwed"
        data-testid="stat-owed"
      >
        <p class="type-meta text-muted" data-testid="stat-net">
          {{ t('home.stats.net', { amount: netLine }) }}
        </p>
      </StatCard>
      <StatCard
        :label="t('home.stats.verified')"
        :value="formatNumber(d.stats.verified_students)"
        :icon="IconStudents"
        data-testid="stat-verified"
      />
      <StatCard
        :label="t('home.stats.rate')"
        :value="activationRateLabel(d.stats.activation_rate)"
        :icon="IconRate"
        data-testid="stat-rate"
      >
        <p class="type-meta text-muted">
          {{
            d.stats.activation_rate.delivered_cards > 0
              ? t('home.stats.rateHint', {
                  activated: formatNumber(d.stats.activation_rate.activated),
                  total: formatNumber(d.stats.activation_rate.delivered_cards),
                })
              : t('home.stats.noCards')
          }}
        </p>
      </StatCard>
    </div>

    <section
      class="flex flex-col gap-3.5 rounded-xl border border-soft bg-surface p-5 shadow-card"
      aria-labelledby="journey-title"
    >
      <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 id="journey-title" class="type-section-title text-primary">
          {{ t('home.journey.title') }}
        </h2>
        <div v-if="universityOptions.length" class="w-64">
          <SelectInput
            v-model="universityId"
            :options="universityOptions"
            :aria-label="t('home.journey.select')"
            data-testid="journey-select"
          />
        </div>
      </div>
      <template v-if="selected">
        <JourneyStepper :steps="steps" :next="next">
          <template v-if="next" #action>
            <AppButton v-if="nextTarget && next.actionLabel" :to="nextTarget.to">{{
              next.actionLabel
            }}</AppButton>
            <span v-else />
          </template>
        </JourneyStepper>
        <p
          v-if="complete"
          class="flex items-center gap-2.5 rounded-md bg-success-surface px-3.5 py-3 type-supporting text-success"
          role="status"
        >
          <Check :size="17" :stroke-width="1.8" aria-hidden="true" />
          {{ t('journey.complete', { name: selected.university.name }) }}
        </p>
      </template>
      <p v-else class="type-body text-muted">
        {{ t('home.journey.none') }}
        <RouterLink
          v-if="session.can('catalog.manage')"
          :to="{ name: 'universities' }"
          class="focus-ring text-brand-text underline"
        >
          {{ t('home.journey.addUniversity') }}
        </RouterLink>
      </p>
    </section>

    <div
      :class="[
        'grid items-start gap-5',
        complete ? 'lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]' : '',
      ]"
    >
      <section
        class="flex flex-col gap-1 rounded-xl border border-soft bg-surface p-5 shadow-card"
        aria-labelledby="needs-title"
      >
        <div class="flex items-center gap-2.5 pb-2">
          <h2 id="needs-title" class="type-section-title text-primary">
            {{ t('home.needs.title') }}
          </h2>
          <AppPill v-if="needsTotal > 0" tone="err">{{ formatNumber(needsTotal) }}</AppPill>
        </div>
        <p
          v-if="needs.length === 0"
          class="py-6 text-center type-body text-muted"
          data-testid="needs-empty"
        >
          {{ t('home.needs.empty') }}
        </p>
        <ul v-else class="flex flex-col" data-testid="needs-list">
          <li
            v-for="item in needs"
            :key="item.id"
            class="flex items-center gap-3.5 border-b border-soft py-3.5 last:border-b-0"
            :data-testid="`needs-${item.key}`"
          >
            <span
              class="grid size-10 shrink-0 place-items-center rounded-md bg-mist text-brand-text"
              aria-hidden="true"
            >
              <component :is="item.icon" :size="20" :stroke-width="1.8" />
            </span>
            <span class="flex min-w-0 flex-1 flex-col gap-0.5">
              <span class="type-section-title text-primary">
                <bdi>{{ item.title }}</bdi>
              </span>
              <span class="type-supporting text-muted">{{ item.hint }}</span>
            </span>
            <AppButton v-if="item.to" variant="secondary" size="sm" :to="item.to">
              {{ item.actionLabel }}
            </AppButton>
          </li>
        </ul>
      </section>

      <section
        v-if="complete"
        class="flex flex-col gap-3 rounded-xl border border-soft bg-surface p-5 shadow-card"
        aria-labelledby="readiness-title"
      >
        <h2 id="readiness-title" class="type-section-title text-primary">
          {{ t('home.readiness.title') }}
        </h2>
        <ul class="flex flex-col gap-3">
          <li
            v-for="u in d.journey.universities"
            :key="u.id"
            class="flex flex-col gap-2.5 rounded-lg bg-mist-2 p-4"
          >
            <span class="flex items-center justify-between gap-2">
              <span class="type-label-strong text-primary">{{ u.name }}</span>
              <UniversityStatusPill :status="u.status" />
            </span>
            <span
              class="h-1.5 overflow-hidden rounded-full bg-neutral"
              role="progressbar"
              :aria-valuenow="u.progress"
              aria-valuemin="0"
              :aria-valuemax="u.total"
              :aria-label="u.name"
            >
              <span
                class="block h-full rounded-full bg-success"
                :style="{ width: `${(u.progress / u.total) * 100}%` }"
              />
            </span>
            <span class="type-meta text-muted">
              {{
                u.progress >= u.total
                  ? t('home.readiness.allDone')
                  : t('home.readiness.step', {
                      k: formatNumber(u.progress + 1),
                      total: formatNumber(u.total),
                    })
              }}
            </span>
          </li>
        </ul>
      </section>
    </div>

    <section
      class="flex flex-col gap-3.5 rounded-xl border border-soft bg-surface p-5 shadow-card"
      aria-labelledby="pipeline-title"
    >
      <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 id="pipeline-title" class="type-section-title text-primary">
          {{ t('home.pipeline.title') }}
        </h2>
        <p class="type-supporting text-muted">{{ t('home.pipeline.hint') }}</p>
      </div>
      <ol
        class="flex flex-col items-stretch gap-2 sm:flex-row sm:items-center"
        data-testid="pipeline"
      >
        <template v-for="(stage, i) in pipeline" :key="stage.key">
          <li
            :class="['flex flex-1 flex-col gap-1 rounded-lg px-4 py-3.5', stage.tone]"
            :data-testid="`pipeline-${stage.key}`"
          >
            <span class="type-label">{{ t(`home.pipeline.${stage.key}`) }}</span>
            <span class="type-metric text-heading">{{ formatNumber(stage.value) }}</span>
          </li>
          <li v-if="i < pipeline.length - 1" class="hidden text-muted sm:block" aria-hidden="true">
            <ArrowLeft :size="16" :stroke-width="1.8" />
          </li>
        </template>
      </ol>
    </section>
  </template>
</template>
