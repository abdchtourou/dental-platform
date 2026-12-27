<script setup lang="ts">
/** Why a tab is locked, and the way to open it: the free course of the term, otherwise a card (frame 05). */
import { computed } from 'vue'
import { useFreeCourse } from '@/composables/useFreeCourse'
import { useStudentStatus } from '@/composables/useStudentStatus'
import { t } from '@/i18n'
import AppSheet from '@/components/ui/AppSheet.vue'
import AppButton from '@/components/ui/AppButton.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import IconLock from '@/assets/figma/lock.svg?component'
import IconQr from '@/assets/figma/qr.svg?component'
import IconTooth from '@/assets/figma/tooth.svg?component'

const props = defineProps<{ tab: string; lock: 'tasks' | 'bookings' }>()
const open = defineModel<boolean>('open', { required: true })

const { verified } = useStudentStatus()
const { offered } = useFreeCourse()
const reason = computed(() => {
  if (!offered.value) return t(`locked.${props.lock}`)
  const text = t(`locked.free.${props.lock}`)
  return verified.value ? text : `${text} ${t('locked.free.afterVerification')}`
})
</script>

<template>
  <AppSheet v-model:open="open" :title="$t('locked.title', { tab })" :description="reason">
    <template #icon><FigmaIcon :icon="IconLock" /></template>
    <AppButton v-if="!offered" block :to="{ name: 'student-subscribe' }" @click="open = false">
      <template #icon><FigmaIcon :icon="IconQr" /></template>
      {{ $t('locked.subscribe') }}
    </AppButton>
    <AppButton v-else-if="verified" block :to="{ name: 'student-free' }" @click="open = false">
      <template #icon><FigmaIcon :icon="IconTooth" /></template>
      {{ $t('free.choose') }}
    </AppButton>
    <AppButton v-else block :to="{ name: 'student-documents' }" @click="open = false">
      {{ $t('locked.free.verification') }}
    </AppButton>
    <AppButton block variant="secondary" @click="open = false">{{ $t('locked.ok') }}</AppButton>
  </AppSheet>
</template>
