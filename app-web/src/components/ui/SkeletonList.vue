<script setup lang="ts">
/**
 * Loading picture of a list, in the shape of what is coming (frames 46, 47): `row` is a list row,
 * `card` a card with a round picture and details.
 */
withDefaults(defineProps<{ kind?: 'row' | 'card'; count?: number }>(), { kind: 'row', count: 3 })
</script>

<template>
  <div role="status" data-loading class="grid gap-4">
    <span class="sr-only">{{ $t('states.loading') }}</span>
    <div
      v-for="i in count"
      :key="i"
      aria-hidden="true"
      :class="[
        'flex animate-pulse gap-3 rounded-xl border border-soft bg-surface',
        kind === 'card' ? 'items-start p-4' : 'min-h-17 items-center p-3',
      ]"
    >
      <span
        :class="[
          'shrink-0 bg-mist',
          kind === 'card' ? 'size-12 rounded-full' : 'size-10.5 rounded-md',
        ]"
      />
      <span class="flex min-w-0 flex-1 flex-col gap-2.5">
        <span class="h-3 w-3/5 max-w-36 rounded-full bg-mist" />
        <span class="h-2.5 w-2/5 max-w-24 rounded-full bg-mist" />
        <span v-if="kind === 'card'" class="mt-2 h-5.5 w-24 rounded-full bg-mist" />
      </span>
      <span v-if="kind === 'row'" class="h-5 w-14 shrink-0 rounded-full bg-mist" />
    </div>
  </div>
</template>
