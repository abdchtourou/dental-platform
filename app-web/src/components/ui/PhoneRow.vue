<script setup lang="ts">
/** The other person's number, once the booking is accepted (student frame 36, patient frame 16). Opens the phone's dialer. */
import FigmaIcon from './FigmaIcon.vue'
import IconPhone from '@/assets/figma/phone.svg?component'

defineProps<{ phone: string; name: string; label?: string }>()
</script>

<template>
  <a
    :href="`tel:${phone.replace(/[^+\d]/g, '')}`"
    :aria-label="$t('bookings.call', { name })"
    class="focus-ring flex min-h-9 items-center justify-end gap-3 rounded-xs bg-mist-2 px-3 py-2 type-supporting text-primary transition-colors hover:bg-mist"
  >
    <span v-if="label" class="me-auto text-secondary">{{ label }}</span>
    <bdi dir="ltr">{{ phone }}</bdi>
    <FigmaIcon :icon="IconPhone" class="text-icon-brand" />
  </a>
</template>
