<script setup lang="ts">
/** University status (PRD 03-UNI, computed by the backend): تعمل / قيد الإعداد / التفعيل موقوف. */
import AppPill, { type PillTone } from '@/components/ui/AppPill.vue'
import type { UniversityStatus } from '@/api/catalog'

defineProps<{ status: UniversityStatus }>()

const tone: Record<UniversityStatus, PillTone> = {
  operating: 'succ',
  setup_in_progress: 'warn',
  activation_paused: 'err',
}
</script>

<template>
  <AppPill :tone="tone[status]">{{ $t(`universities.status.${status}`) }}</AppPill>
</template>
