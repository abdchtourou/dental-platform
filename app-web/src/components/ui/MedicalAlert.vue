<script setup lang="ts">
/** What a student must know about a patient's health before treating them (frames 09, 33). */
import AppPill from './AppPill.vue'
import FigmaIcon from './FigmaIcon.vue'
import IconWarn from '@/assets/figma/note-warn.svg?component'

defineProps<{ conditions: string[]; note?: string | null }>()
</script>

<template>
  <section class="flex min-w-0 flex-col gap-2 rounded-xl bg-error-strong p-4 text-on-brand">
    <h2 class="flex items-center gap-2 type-notice-title">
      <FigmaIcon :icon="IconWarn" />
      {{ $t('bookings.alert') }}
    </h2>
    <p v-if="conditions.length" class="flex flex-wrap gap-1.5">
      <AppPill v-for="condition in conditions" :key="condition" tone="on-dark">
        {{ condition }}
      </AppPill>
    </p>
    <p v-if="note" class="type-supporting break-words whitespace-pre-line">{{ note }}</p>
  </section>
</template>
