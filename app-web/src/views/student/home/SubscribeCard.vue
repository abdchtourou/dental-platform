<script setup lang="ts">
/**
 * The navy card that starts everything: three steps and one button. `free` (launch frames 04, 12): the
 * free course of the term, locked until the account is verified. Otherwise (frame 04): the paid card.
 */
import { computed } from 'vue'
import { formatNumber } from '@/lib/format'
import AppButton from '@/components/ui/AppButton.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import IconLock from '@/assets/figma/lock.svg?component'
import IconQr from '@/assets/figma/qr.svg?component'
import IconTooth from '@/assets/figma/tooth.svg?component'
import Pattern from '@/assets/figma/card-pattern.svg?component'

const props = defineProps<{ free: boolean; verified: boolean }>()

const texts = computed(() => (props.free ? 'free.card' : 'home.start'))
const icon = computed(() => (props.free ? IconTooth : IconQr))
const steps = computed(() =>
  props.free ? ['verify', 'choose', 'publish'] : ['buy', 'scratch', 'open'],
)
const locked = computed(() => props.free && !props.verified)
</script>

<template>
  <section class="flex min-w-0 flex-col gap-3 rounded-xl bg-brand p-4 text-on-brand shadow-hero">
    <div class="flex items-center gap-3">
      <span class="grid size-12 shrink-0 place-items-center rounded-md bg-on-dark-soft">
        <FigmaIcon :icon="icon" class="size-6.5" />
      </span>
      <div class="min-w-0 flex-1">
        <h2 class="type-card-title">{{ $t(`${texts}.title`) }}</h2>
        <p class="type-supporting text-on-dark-secondary">{{ $t(`${texts}.body`) }}</p>
      </div>
    </div>
    <div class="relative -mx-4 px-4">
      <Pattern aria-hidden="true" class="absolute end-0 bottom-0 max-[359px]:hidden" />
      <ol class="relative flex flex-col gap-1.5">
        <li v-for="(step, i) in steps" :key="step" class="flex items-center gap-3 type-compact">
          <span
            class="grid size-5.5 shrink-0 place-items-center rounded-full bg-on-dark-muted type-nav-strong"
            aria-hidden="true"
          >
            {{ formatNumber(i + 1) }}
          </span>
          {{ $t(`${texts}.steps.${step}`) }}
        </li>
      </ol>
    </div>
    <AppButton
      block
      variant="on-brand"
      :disabled="locked"
      :to="{ name: free ? 'student-free' : 'student-subscribe' }"
    >
      <template #icon><FigmaIcon :icon="locked ? IconLock : icon" /></template>
      {{ $t(locked ? 'free.card.locked' : free ? 'free.choose' : 'home.openWithCard') }}
    </AppButton>
  </section>
</template>
