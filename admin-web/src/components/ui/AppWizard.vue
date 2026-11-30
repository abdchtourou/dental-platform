<script setup lang="ts">
/**
 * Wizard (Figma frames 21–24): a modal with one 4 px progress segment per step (brand up to the current
 * step, neutral after it), «الخطوة ١ من ٣: …» in 12 px muted, then the step content. Footer: Cancel on
 * the first step, Back afterwards, and Next / the finish label on the last step.
 */
import { computed } from 'vue'
import AppModal from './AppModal.vue'
import AppButton from './AppButton.vue'
import { formatNumber } from '@/lib/format'

const props = withDefaults(
  defineProps<{
    title: string
    steps: { title: string }[]
    finishLabel: string
    canNext?: boolean
    busy?: boolean
  }>(),
  { canNext: true, busy: false },
)
const emit = defineEmits<{ finish: []; cancel: [] }>()
const open = defineModel<boolean>('open', { required: true })
const step = defineModel<number>('step', { default: 0 })

const isLast = computed(() => step.value >= props.steps.length - 1)
const current = computed(() => props.steps[step.value])

function next() {
  if (!props.canNext || props.busy) return
  if (isLast.value) emit('finish')
  else step.value += 1
}

function back() {
  if (step.value === 0) {
    emit('cancel')
    open.value = false
  } else step.value -= 1
}
</script>

<template>
  <AppModal v-model:open="open" :title="title" :persistent="busy">
    <div
      class="flex gap-2"
      role="progressbar"
      :aria-label="$t('common.wizardProgress', { title })"
      :aria-valuemin="1"
      :aria-valuemax="steps.length"
      :aria-valuenow="step + 1"
      :aria-valuetext="
        current
          ? $t('common.stepOf', {
              current: formatNumber(step + 1),
              total: formatNumber(steps.length),
              title: current.title,
            })
          : undefined
      "
    >
      <span
        v-for="(s, i) in steps"
        :key="i"
        :class="['h-1 flex-1 rounded-[4px]', i <= step ? 'bg-brand' : 'bg-neutral']"
      />
    </div>
    <p v-if="current" class="type-meta text-muted">
      {{
        $t('common.stepOf', {
          current: formatNumber(step + 1),
          total: formatNumber(steps.length),
          title: current.title,
        })
      }}
    </p>
    <slot :step="step" />
    <template #footer>
      <AppButton variant="secondary" :disabled="busy" @click="back">
        {{ step === 0 ? $t('common.cancel') : $t('common.back') }}
      </AppButton>
      <AppButton :disabled="!canNext" :loading="busy && isLast" @click="next">
        {{ isLast ? finishLabel : $t('common.next') }}
      </AppButton>
    </template>
  </AppModal>
</template>
