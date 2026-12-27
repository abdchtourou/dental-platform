<script setup lang="ts">
/** «تقدّمك في المقررات» (frame 22): all courses together. Opens the details. */
import { formatNumber } from '@/lib/format'
import ProgressBar from '@/components/ui/ProgressBar.vue'

defineProps<{ done: number; required: number }>()
</script>

<template>
  <RouterLink
    :to="{ name: 'student-progress' }"
    class="focus-ring flex flex-col gap-3 rounded-xl border border-soft bg-surface p-4 shadow-card transition-colors hover:bg-mist-2"
  >
    <span class="flex items-center justify-between gap-3">
      <span class="type-notice-title text-primary">{{ $t('progress.card') }}</span>
      <span class="type-supporting text-secondary">
        {{ $t('progress.ofCases', { done: formatNumber(done), total: formatNumber(required) }) }}
      </span>
    </span>
    <ProgressBar :value="done" :max="required" :label="$t('progress.card')" />
  </RouterLink>
</template>
