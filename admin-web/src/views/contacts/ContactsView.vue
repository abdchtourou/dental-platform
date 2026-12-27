<script setup lang="ts">
/**
 * «بحاجة تواصل» (BE-37, FE-28; no Figma frame, built from the panel's own table, chips and pills). The team
 * opens WhatsApp with a ready text (no names, nothing medical), then presses «تم التواصل». Every role with
 * `contacts.handle`. The filters live in the URL; names and phones never do. Nothing here changes a booking.
 */
import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { MessageCircle } from 'lucide-vue-next'
import {
  CONTACT_KINDS,
  contactKeys,
  listContacts,
  markContacted,
  type Contact,
  type ContactKind,
  type ContactStatus,
} from '@/api/contacts'
import { isApiError } from '@/api/errors'
import { NAV_BADGES_KEY } from '@/composables/useNavBadges'
import { useToastStore } from '@/stores/toast'
import { errorMessage } from '@/lib/errorMessage'
import { formatDateTime, formatRelative } from '@/lib/format'
import PageHeader from '@/components/ui/PageHeader.vue'
import FilterChips from '@/components/ui/FilterChips.vue'
import DataTable, { type Column } from '@/components/ui/DataTable.vue'
import AppPill, { type PillTone } from '@/components/ui/AppPill.vue'
import AppButton from '@/components/ui/AppButton.vue'
import NoteBox from '@/components/ui/NoteBox.vue'

const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const toast = useToastStore()
const queryClient = useQueryClient()

function setQuery(part: Record<string, string | undefined>) {
  void router.replace({ query: { ...route.query, page: undefined, ...part } })
}
const status = computed<ContactStatus>({
  get: () => (route.query.status === 'done' ? 'done' : 'open'),
  set: (value) => setQuery({ status: value === 'open' ? undefined : value }),
})
const kind = computed<ContactKind | 'all'>({
  get: () => CONTACT_KINDS.find((k) => k === route.query.kind) ?? 'all',
  set: (value) => setQuery({ kind: value === 'all' ? undefined : value }),
})
const page = computed<number>({
  get: () => Math.max(1, Number(route.query.page) || 1),
  set: (value) => setQuery({ page: value > 1 ? String(value) : undefined }),
})

const query = useQuery({
  queryKey: computed(() => contactKeys.list(status.value, kind.value, page.value)),
  queryFn: () => listContacts(status.value, kind.value, page.value),
  placeholderData: keepPreviousData,
  refetchInterval: 60_000,
})
const statusChips = computed(() =>
  (['open', 'done'] as const).map((s) => ({
    value: s,
    label: t(`contacts.statuses.${s}`),
    count: s === 'open' ? (query.data.value?.open_count ?? null) : null,
  })),
)
const kindChips = computed(() =>
  (['all', ...CONTACT_KINDS] as const).map((k) => ({ value: k, label: t(`contacts.kinds.${k}`) })),
)

const columns = computed<Column[]>(() => [
  { key: 'person', label: t('contacts.columns.person') },
  { key: 'kind', label: t('contacts.columns.kind') },
  { key: 'about', label: t('contacts.columns.about') },
  { key: 'since', label: t(`contacts.columns.${status.value === 'open' ? 'since' : 'done'}`) },
  ...(status.value === 'open'
    ? [
        {
          key: 'actions',
          label: t('contacts.columns.actions'),
          align: 'end' as const,
          hideLabel: true,
        },
      ]
    : []),
])
const tones: Record<ContactKind, PillTone> = {
  seat_offered: 'warn',
  new_booking: 'brand',
  booking_answered: 'succ',
}
const rowKey = (c: Contact) => c.id

const done = useMutation({
  mutationFn: (c: Contact) => markContacted(c.id),
  onSuccess: (c) =>
    toast.success(t(c.kind === 'seat_offered' ? 'contacts.doneOffer' : 'contacts.done')),
  // 409: a colleague was faster, or it is no longer needed. The fresh list shows it.
  onError: (e) => toast.show(errorMessage(e), isApiError(e) && e.isConflict ? 'warn' : 'err'),
  onSettled: () =>
    Promise.all([
      queryClient.invalidateQueries({ queryKey: contactKeys.all }),
      queryClient.invalidateQueries({ queryKey: NAV_BADGES_KEY }),
    ]),
})
const isBusy = (c: Contact) => done.isPending.value && done.variables.value?.id === c.id
</script>

<template>
  <PageHeader :title="t('contacts.title')" :description="t('contacts.description')" />
  <NoteBox>{{ t('contacts.note') }}</NoteBox>
  <div class="flex flex-wrap items-center gap-x-6 gap-y-3">
    <FilterChips v-model="status" :options="statusChips" :label="t('contacts.statusLabel')" />
    <FilterChips v-model="kind" :options="kindChips" :label="t('contacts.kindLabel')" />
  </div>
  <DataTable
    :columns="columns"
    :rows="query.data.value?.data ?? []"
    :row-key="rowKey"
    :caption="t('contacts.title')"
    :loading="query.isPending.value"
    :error="query.data.value ? null : query.error.value"
    :empty-text="t(`contacts.empty.${status}`)"
    :meta="query.data.value?.meta ?? null"
    :min-width="860"
    @page="page = $event"
    @retry="query.refetch()"
  >
    <template #cell-person="{ row }">
      <span class="flex flex-col gap-0.5">
        <span class="type-label-strong text-primary">{{ row.recipient.full_name }}</span>
        <span class="type-meta text-muted">
          {{ t(`contacts.recipient.${row.recipient.type}`) }} ·
          <a
            :href="`tel:${row.recipient.phone.replace(/[^+\d]/g, '')}`"
            class="focus-ring rounded-xs text-brand-text underline"
            ><bdi dir="ltr">{{ row.recipient.phone }}</bdi></a
          >
        </span>
      </span>
    </template>
    <template #cell-kind="{ row }">
      <AppPill :tone="tones[row.kind]">{{ t(`contacts.kinds.${row.kind}`) }}</AppPill>
    </template>
    <template #cell-about="{ row }">
      <span class="flex flex-col gap-0.5">
        <span>{{ row.treatment ?? '—' }}</span>
        <span v-if="row.doctor || row.booking_status" class="type-meta text-muted">
          {{
            [
              row.doctor && t('contacts.with', { name: row.doctor }),
              row.booking_status && t(`bookingStatus.${row.booking_status}`),
            ]
              .filter(Boolean)
              .join(' · ')
          }}
        </span>
      </span>
    </template>
    <template #cell-since="{ row }">
      <span class="flex flex-col gap-0.5">
        <time
          :datetime="(status === 'open' ? row.created_at : row.done_at) ?? undefined"
          :title="formatDateTime(status === 'open' ? row.created_at : row.done_at)"
          >{{ formatRelative(status === 'open' ? row.created_at : row.done_at) }}</time
        >
        <span v-if="row.done_by" class="type-meta text-muted">{{ row.done_by.full_name }}</span>
      </span>
    </template>
    <template #cell-actions="{ row }">
      <span v-if="row.status === 'open'" class="inline-flex items-center justify-end gap-2">
        <a
          v-if="row.whatsapp_url"
          :href="row.whatsapp_url"
          target="_blank"
          rel="noopener noreferrer"
          :aria-label="t('contacts.openFor', { name: row.recipient.full_name })"
          class="focus-ring inline-flex h-9.25 items-center gap-1.5 rounded-md border border-soft px-3 type-meta whitespace-nowrap text-brand-text hover:bg-mist-2"
        >
          <MessageCircle :size="14" :stroke-width="1.8" aria-hidden="true" />
          {{ t('contacts.open') }}
        </a>
        <span v-else class="type-meta whitespace-nowrap text-muted">
          {{ t(row.whatsapp_consent ? 'contacts.badPhone' : 'contacts.noConsent') }}
        </span>
        <AppButton size="sm" :loading="isBusy(row)" @click="done.mutate(row)">
          {{ t('contacts.markDone') }}
        </AppButton>
      </span>
    </template>
  </DataTable>
</template>
