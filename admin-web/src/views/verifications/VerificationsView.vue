<script setup lang="ts">
/**
 * Verification queue (Figma frames 41, 42, 62; PRD 03-VER). Super admin and auditor only (the route and
 * the sidebar item need `verifications.review`).
 *
 * The queue (oldest first, with the pending count) never carries documents. The detail, which is
 * audited on the server, is requested only when the reviewer opens a request (/verifications/:id):
 * the page does not open the first request by itself (design_questions #55).
 */
import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { keepPreviousData, useQuery } from '@tanstack/vue-query'
import {
  listPendingVerifications,
  verificationKeys,
  type VerificationRow,
} from '@/api/verifications'
import { formatNumber, formatRelative } from '@/lib/format'
import { initial } from '@/lib/verification'
import PageHeader from '@/components/ui/PageHeader.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import LoadingState from '@/components/ui/LoadingState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppPill from '@/components/ui/AppPill.vue'
import VerificationReview from './VerificationReview.vue'

const route = useRoute()
const router = useRouter()
const { t } = useI18n()

const page = computed<number>({
  get: () => Math.max(1, Number(route.query.page) || 1),
  set: (value) =>
    void router.replace({ query: { ...route.query, page: value > 1 ? String(value) : undefined } }),
})
const selectedId = computed(() => (route.params.id ? Number(route.params.id) : null))

const queue = useQuery({
  queryKey: computed(() => verificationKeys.queue(page.value)),
  queryFn: () => listPendingVerifications(page.value),
  placeholderData: keepPreviousData,
})
const rows = computed<VerificationRow[]>(() => queue.data.value?.data ?? [])
const pendingCount = computed(() => queue.data.value?.pending_count ?? 0)
const meta = computed(() => queue.data.value?.meta ?? null)
const queueEmpty = computed(() => queue.isSuccess.value && pendingCount.value === 0)

function go(id: number | null) {
  void router.replace(
    id === null
      ? { name: 'verifications', query: route.query }
      : { name: 'verifications', params: { id }, query: route.query },
  )
}

/** After a 409 the queue is refreshed first, then the next request is opened. */
async function refreshQueue(): Promise<number[]> {
  const result = await queue.refetch()
  return (result.data?.data ?? []).map((r) => r.id)
}
</script>

<template>
  <PageHeader
    :title="t('verifications.title')"
    :description="queueEmpty && selectedId === null ? undefined : t('verifications.description')"
  />

  <LoadingState v-if="queue.isPending.value" />
  <ErrorState v-else-if="queue.error.value" :error="queue.error.value" @retry="queue.refetch()" />
  <EmptyState v-else-if="queueEmpty && selectedId === null">
    {{ t('verifications.emptyQueue') }}
  </EmptyState>

  <div
    v-else
    class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.6fr)]"
  >
    <section
      class="flex flex-col gap-1 rounded-xl border border-soft bg-surface p-3 shadow-card"
      :aria-label="t('verifications.queueLabel')"
    >
      <div class="flex items-center justify-between gap-2 px-2 pt-1 pb-2">
        <h2 class="type-section-title text-primary">{{ t('verifications.queueLabel') }}</h2>
        <AppPill tone="warn" data-testid="pending-count">
          {{ t('verifications.pendingCount', { count: formatNumber(pendingCount) }) }}
        </AppPill>
      </div>
      <p v-if="rows.length === 0" class="px-2 py-6 text-center type-body text-muted">
        {{ t('verifications.emptyQueue') }}
      </p>
      <ul v-else class="flex flex-col gap-1">
        <li v-for="row in rows" :key="row.id">
          <RouterLink
            :to="{ name: 'verifications', params: { id: row.id }, query: route.query }"
            :aria-current="row.id === selectedId ? 'true' : undefined"
            :class="[
              'focus-ring flex items-center gap-3.5 rounded-lg border px-3 py-3',
              row.id === selectedId ? 'border-input bg-mist' : 'border-transparent hover:bg-mist-2',
            ]"
          >
            <span
              class="grid size-9 shrink-0 place-items-center rounded-full bg-mist type-label-strong text-brand-text"
              aria-hidden="true"
              >{{ initial(row.student.full_name) }}</span
            >
            <span class="flex min-w-0 flex-col">
              <span class="truncate type-section-title text-primary">{{
                row.student.full_name
              }}</span>
              <span class="truncate type-supporting text-muted">
                {{
                  t('verifications.queueMeta', {
                    university: row.university.name,
                    ago: formatRelative(row.submitted_at),
                  })
                }}
              </span>
            </span>
          </RouterLink>
        </li>
      </ul>
      <nav
        v-if="meta && meta.last_page > 1"
        :aria-label="t('table.pagination')"
        class="flex items-center justify-between gap-2 px-2 pt-2 type-meta text-muted"
      >
        <span>{{
          t('table.pageOf', { page: formatNumber(meta.page), last: formatNumber(meta.last_page) })
        }}</span>
        <span class="flex gap-2">
          <AppButton
            variant="secondary"
            size="sm"
            :disabled="meta.page <= 1"
            @click="page = meta.page - 1"
            >{{ t('table.previous') }}</AppButton
          >
          <AppButton
            variant="secondary"
            size="sm"
            :disabled="meta.page >= meta.last_page"
            @click="page = meta.page + 1"
            >{{ t('table.next') }}</AppButton
          >
        </span>
      </nav>
    </section>

    <VerificationReview
      v-if="selectedId !== null"
      :id="selectedId"
      :key="selectedId"
      :refresh-queue="refreshQueue"
      @go="go"
    />
    <EmptyState v-else>
      {{ t('verifications.pickOne') }}
      <span class="mt-1 block type-meta">{{ t('verifications.pickOneHint') }}</span>
    </EmptyState>
  </div>
</template>
