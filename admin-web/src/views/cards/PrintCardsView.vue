<script setup lang="ts">
/**
 * The cards of an exported file with both QR codes and the backup code, to print or to scan [not drawn].
 * The server keeps only hashes after the export, so the admin opens the CSV here. It is read in the
 * browser and held in this component only: never sent, cached, stored or logged.
 */
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { FolderOpen, Printer } from 'lucide-vue-next'
import { activationQrText, parseCardFile, type PrintedCard } from '@/lib/cardFile'
import { formatNumber } from '@/lib/format'
import PageHeader from '@/components/ui/PageHeader.vue'
import AppButton from '@/components/ui/AppButton.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import CardPreview from '@/components/domain/CardPreview.vue'

const PAGE_SIZE = 20

const { t } = useI18n()
const picker = ref<HTMLInputElement | null>(null)
const cards = ref<PrintedCard[]>([])
const error = ref<string | null>(null)
const page = ref(1)

const lastPage = computed(() => Math.ceil(cards.value.length / PAGE_SIZE))
const shown = computed(() =>
  cards.value.slice((page.value - 1) * PAGE_SIZE, page.value * PAGE_SIZE),
)

async function read(event: Event) {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file) return
  const parsed = await file.text().then(parseCardFile, () => null)
  input.value = '' // the same file can be picked again
  cards.value = parsed ?? []
  page.value = 1
  error.value = parsed ? null : t('printCards.invalid')
}

function print() {
  window.print()
}
</script>

<template>
  <PageHeader
    class="print:hidden"
    :title="t('printCards.title')"
    :description="t('printCards.description')"
    :breadcrumb="[
      { label: t('nav.batches'), to: { name: 'batches' } },
      { label: t('printCards.title') },
    ]"
  >
    <template v-if="cards.length" #actions>
      <AppButton variant="secondary" @click="picker?.click()">
        {{ t('printCards.another') }}
      </AppButton>
      <AppButton @click="print">
        <template #icon><Printer :size="18" :stroke-width="1.8" aria-hidden="true" /></template>
        {{ t('printCards.print') }}
      </AppButton>
    </template>
  </PageHeader>

  <input
    ref="picker"
    type="file"
    accept=".csv,text/csv"
    class="hidden"
    :aria-label="t('printCards.pick')"
    @change="read"
  />

  <NoteBox v-if="error" tone="err" live class="print:hidden">{{ error }}</NoteBox>

  <EmptyState v-if="!cards.length">
    {{ t('printCards.empty') }}
    <template #action>
      <AppButton @click="picker?.click()">
        <template #icon><FolderOpen :size="18" :stroke-width="1.8" aria-hidden="true" /></template>
        {{ t('printCards.pick') }}
      </AppButton>
    </template>
  </EmptyState>

  <template v-else>
    <NoteBox tone="warn" class="print:hidden">{{ t('printCards.warning') }}</NoteBox>

    <ul class="grid grid-cols-1 gap-5 md:grid-cols-2 2xl:grid-cols-3 print:grid-cols-2">
      <li
        v-for="card in shown"
        :key="card.serial"
        class="flex break-inside-avoid flex-col gap-3.5 rounded-xl border border-soft bg-surface p-5 shadow-card print:shadow-none"
      >
        <CardPreview :serial="card.serial" :activation="activationQrText(card)" />
        <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2">
          <dt class="type-supporting text-muted">{{ t('cardLookup.label') }}</dt>
          <dd class="text-end type-mono-strong text-primary">
            <span dir="ltr">{{ card.serial }}</span>
          </dd>
          <dt class="type-supporting text-muted">{{ t('printCards.backup') }}</dt>
          <dd class="text-end type-mono-strong text-primary">
            <span dir="ltr">{{ card.backupCode }}</span>
          </dd>
        </dl>
      </li>
    </ul>

    <nav
      v-if="lastPage > 1"
      :aria-label="t('table.pagination')"
      class="flex flex-wrap items-center justify-between gap-3 type-meta text-muted print:hidden"
    >
      <span>
        {{ t('table.pageOf', { page: formatNumber(page), last: formatNumber(lastPage) }) }}
        · {{ t('table.total', { total: formatNumber(cards.length) }) }}
      </span>
      <span class="flex gap-2">
        <AppButton variant="secondary" size="sm" :disabled="page <= 1" @click="page--">
          {{ t('table.previous') }}
        </AppButton>
        <AppButton variant="secondary" size="sm" :disabled="page >= lastPage" @click="page++">
          {{ t('table.next') }}
        </AppButton>
      </span>
    </nav>
  </template>
</template>
