<script setup lang="ts">
/** Label and value rows (frames 33, 43). `ltr`: numbers and addresses that read left to right. */
defineProps<{ rows: { label: string; value: string; ltr?: boolean }[] }>()
</script>

<template>
  <dl class="flex flex-col gap-3">
    <div v-for="row in rows" :key="row.label" class="flex gap-3">
      <dt class="w-26 shrink-0 type-compact text-secondary">{{ row.label }}</dt>
      <dd class="min-w-0 flex-1 type-label break-words text-primary">
        <bdi :dir="row.ltr ? 'ltr' : undefined">{{ row.value }}</bdi>
      </dd>
    </div>
  </dl>
</template>
