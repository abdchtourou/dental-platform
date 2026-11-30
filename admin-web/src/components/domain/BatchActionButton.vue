<script setup lang="ts">
/**
 * The next-step button of a batch row (Figma frames 06, 17): export = soft with the print icon,
 * deliver = primary with the box icon, otherwise «التفاصيل». Every variant opens the batch drawer.
 * Icons are lucide vectors (Printer, Package) at the frame's size and stroke (design_questions #54).
 */
import { computed } from 'vue'
import type { BatchRow } from '@/api/catalog'
import { rowAction } from '@/lib/batch'
import { useSessionStore } from '@/stores/session'
import AppButton from '@/components/ui/AppButton.vue'
import { Package, Printer } from 'lucide-vue-next'

const props = defineProps<{ row: Pick<BatchRow, 'next_action' | 'code'> }>()
defineEmits<{ open: [] }>()
const session = useSessionStore()
const action = computed(() => rowAction(props.row, session.can))
</script>

<template>
  <AppButton v-if="action === 'export'" variant="soft" size="sm" @click.stop="$emit('open')">
    <template #icon><Printer :size="18" :stroke-width="1.8" aria-hidden="true" /></template>
    {{ $t('batches.actions.export') }}
  </AppButton>
  <AppButton v-else-if="action === 'deliver'" size="sm" @click.stop="$emit('open')">
    <template #icon><Package :size="18" :stroke-width="1.8" aria-hidden="true" /></template>
    {{ $t('batches.actions.deliver') }}
  </AppButton>
  <AppButton v-else-if="action === 'approve'" size="sm" @click.stop="$emit('open')">
    {{ $t('batches.actions.approve') }}
  </AppButton>
  <AppButton v-else variant="secondary" size="sm" @click.stop="$emit('open')">
    {{ $t(action === 'generating' ? 'batches.actions.generating' : 'batches.actions.details') }}
  </AppButton>
</template>
