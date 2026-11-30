<script setup lang="ts" generic="T extends object">
/**
 * Table from Figma frame 17 (215:8132): white card radius 16, header row on mist (12 px Bold secondary,
 * height 40), cells 16 px secondary with 13/16 padding and a soft top border. Clickable rows (mouse and
 * Enter/Space), a selected row, horizontal scroll on narrow screens, pagination ({data, meta}),
 * loading, empty and error states. Cells are customised with `#cell-<key>` slots.
 */
import { computed } from 'vue'
import LoadingState from './LoadingState.vue'
import ErrorState from './ErrorState.vue'
import AppButton from './AppButton.vue'
import { formatNumber } from '@/lib/format'

export interface Column {
  key: string
  label: string
  /** `end` aligns numbers and actions to the inline end (PRD: «أعمدة محاذاة للنهاية»). */
  align?: 'start' | 'end'
  /** Visually hidden header (e.g. an actions column). */
  hideLabel?: boolean
  class?: string
}

export interface PageMeta {
  page: number
  page_size: number
  total: number
  last_page: number
}

const props = withDefaults(
  defineProps<{
    columns: Column[]
    rows: T[]
    rowKey: (row: T) => string | number
    caption: string
    loading?: boolean
    error?: unknown
    emptyText?: string
    selectedKey?: string | number | null
    clickable?: boolean
    meta?: PageMeta | null
    /** Minimum table width before it scrolls horizontally (narrow side-by-side tables use less). */
    minWidth?: number
  }>(),
  { loading: false, clickable: false, selectedKey: null, meta: null, minWidth: 560 },
)

const emit = defineEmits<{ rowClick: [row: T]; page: [page: number]; retry: [] }>()

const showPagination = computed(() => props.meta !== null && props.meta.last_page > 1)

function cellValue(row: T, key: string): unknown {
  return (row as Record<string, unknown>)[key]
}

function onRowKey(event: KeyboardEvent, row: T) {
  if (!props.clickable) return
  if (event.key === 'Enter' || event.key === ' ') {
    event.preventDefault()
    emit('rowClick', row)
  }
}
</script>

<template>
  <div class="flex flex-col gap-3">
    <ErrorState v-if="error && !loading" :error="error" @retry="emit('retry')" />
    <div v-else class="overflow-hidden rounded-xl border border-soft bg-surface shadow-table">
      <div class="relative overflow-x-auto" data-scroll-x>
        <table
          class="w-full border-collapse"
          :style="{ minWidth: `${minWidth}px` }"
          :aria-busy="loading || undefined"
        >
          <caption class="sr-only">
            {{
              caption
            }}
          </caption>
          <thead>
            <tr>
              <th
                v-for="col in columns"
                :key="col.key"
                scope="col"
                :class="[
                  'h-10 bg-mist px-4 py-3 type-th whitespace-nowrap text-secondary',
                  col.align === 'end' ? 'text-end' : 'text-start',
                  col.class,
                ]"
              >
                <span :class="{ 'sr-only': col.hideLabel }">{{ col.label }}</span>
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="loading">
              <td :colspan="columns.length" class="border-t border-soft">
                <LoadingState bare />
              </td>
            </tr>
            <tr v-else-if="rows.length === 0">
              <td
                :colspan="columns.length"
                class="border-t border-soft px-4 py-9 text-center type-body text-muted"
              >
                <slot name="empty">{{ emptyText ?? $t('table.empty') }}</slot>
              </td>
            </tr>
            <template v-else>
              <tr
                v-for="row in rows"
                :key="rowKey(row)"
                :tabindex="clickable ? 0 : undefined"
                :aria-current="rowKey(row) === selectedKey ? 'true' : undefined"
                :class="[
                  clickable ? 'focus-ring cursor-pointer hover:bg-mist-2' : '',
                  rowKey(row) === selectedKey ? 'bg-mist-2' : '',
                ]"
                @click="clickable && emit('rowClick', row)"
                @keydown="onRowKey($event, row)"
              >
                <td
                  v-for="col in columns"
                  :key="col.key"
                  :class="[
                    'h-[63px] border-t border-soft px-4 py-3 type-td text-secondary',
                    col.align === 'end' ? 'text-end' : 'text-start',
                    col.class,
                  ]"
                >
                  <slot :name="`cell-${col.key}`" :row="row" :value="cellValue(row, col.key)">
                    {{ cellValue(row, col.key) ?? '—' }}
                  </slot>
                </td>
              </tr>
            </template>
          </tbody>
        </table>
      </div>
    </div>

    <nav
      v-if="showPagination && meta"
      :aria-label="$t('table.pagination')"
      class="flex flex-wrap items-center justify-between gap-3 type-meta text-muted"
    >
      <span>
        {{
          $t('table.pageOf', { page: formatNumber(meta.page), last: formatNumber(meta.last_page) })
        }}
        · {{ $t('table.total', { total: formatNumber(meta.total) }) }}
      </span>
      <span class="flex gap-2">
        <AppButton
          variant="secondary"
          size="sm"
          :disabled="meta.page <= 1 || loading"
          @click="emit('page', meta.page - 1)"
        >
          {{ $t('table.previous') }}
        </AppButton>
        <AppButton
          variant="secondary"
          size="sm"
          :disabled="meta.page >= meta.last_page || loading"
          @click="emit('page', meta.page + 1)"
        >
          {{ $t('table.next') }}
        </AppButton>
      </span>
    </nav>
  </div>
</template>
