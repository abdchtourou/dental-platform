<script setup lang="ts">
/**
 * Batch stage indicator (Figma frame 25, 215:10562): 4 stages with 22 px numbered circles and 12 px
 * labels joined by 18×2 connectors. The current stage is brand with a bold label; earlier stages are
 * done (success ✓, assumption: Figma only shows the first stage active); later ones are neutral.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { formatNumber } from '@/lib/format'

/**
 * 1 = generated, 2 = printed, 3 = at the office, 4 = students activating.
 * 0 = no current stage: awaiting approval, generating, or disabled (frame 28 shows every stage neutral).
 */
const props = defineProps<{ current: 0 | 1 | 2 | 3 | 4 }>()
const { t } = useI18n()

const stages = computed(() =>
  (['generated', 'printed', 'delivered', 'activation'] as const).map((key, i) => {
    const n = i + 1
    const state =
      props.current === 0
        ? 'upcoming'
        : n < props.current
          ? 'done'
          : n === props.current
            ? 'current'
            : 'upcoming'
    return { key, n, state, label: t(`batchSteps.${key}`) }
  }),
)
</script>

<template>
  <ol class="flex flex-wrap items-center gap-1.5" :aria-label="$t('batchSteps.label')">
    <template v-for="(stage, i) in stages" :key="stage.key">
      <li v-if="i > 0" class="h-0.5 w-4.5 bg-disabled-ink" aria-hidden="true" />
      <li
        class="flex items-center gap-1.5"
        :aria-current="stage.state === 'current' ? 'step' : undefined"
      >
        <span
          :class="[
            'grid size-5.5 place-items-center rounded-[11px] type-badge',
            stage.state === 'current'
              ? 'bg-brand text-on-brand'
              : stage.state === 'done'
                ? 'bg-success text-on-success'
                : 'bg-neutral text-secondary',
          ]"
          aria-hidden="true"
        >
          {{ stage.state === 'done' ? '✓' : formatNumber(stage.n) }}
        </span>
        <span
          :class="
            stage.state === 'current' ? 'type-status-strong text-primary' : 'type-meta text-muted'
          "
        >
          {{ stage.label }}
        </span>
      </li>
    </template>
  </ol>
</template>
