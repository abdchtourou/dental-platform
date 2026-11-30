<script setup lang="ts">
/**
 * Batch stage pill (Figma frame 17): مولّدة neutral, مطبوعة warning, لدى المكتب brand, معطّلة error.
 * pending_approval and generating are not drawn: warning and neutral (docs/design_questions.md).
 */
import AppPill, { type PillTone } from '@/components/ui/AppPill.vue'
import type { BatchStage } from '@/api/catalog'

defineProps<{ stage: BatchStage }>()

const tone: Record<BatchStage, PillTone> = {
  pending_approval: 'warn',
  generating: 'neu',
  generated: 'neu',
  printed: 'warn',
  delivered: 'brand',
  disabled: 'err',
}
</script>

<template>
  <AppPill :tone="tone[stage]">{{ $t(`stages.${stage}`) }}</AppPill>
</template>
