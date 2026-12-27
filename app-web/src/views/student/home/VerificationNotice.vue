<script setup lang="ts">
/** State of the account check (frames 04, 08): under review, refused or no document yet. Verified: nothing. */
import { computed } from 'vue'
import type { fetchVerification } from '@/api/student'
import { rejectionReason } from '@/lib/verification'
import NoteBox from '@/components/ui/NoteBox.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import IconClock from '@/assets/figma/clock.svg?component'
import IconWarn from '@/assets/figma/note-warn.svg?component'

const props = defineProps<{
  status: Awaited<ReturnType<typeof fetchVerification>>
  /** The next step is the free course, not a card. */
  free?: boolean
}>()

const rejected = computed(() => props.status.eligibility_status === 'rejected')
const reason = computed(() => rejectionReason(props.status.rejection_reason))
</script>

<template>
  <template v-if="status.eligibility_status !== 'verified'">
    <NoteBox v-if="!status.can_submit" tone="warn">
      <template #icon><FigmaIcon :icon="IconClock" /></template>
      <strong class="font-bold">{{ $t('verification.pending.title') }}</strong>
      {{ $t(free ? 'verification.pending.free' : 'verification.pending.body') }}
    </NoteBox>
    <NoteBox v-else :tone="rejected ? 'err' : 'warn'">
      <template #icon><FigmaIcon :icon="IconWarn" /></template>
      <strong class="font-bold">
        {{
          !rejected
            ? $t('verification.missing.title')
            : $t(reason ? 'verification.rejected.title' : 'verification.rejected.titleNoReason')
        }}
      </strong>
      {{ rejected ? reason : '' }}
      <RouterLink
        :to="{ name: 'student-documents' }"
        class="focus-ring ms-1 type-label-strong underline"
      >
        {{ $t(rejected ? 'verification.rejected.action' : 'verification.missing.action') }}
      </RouterLink>
    </NoteBox>
  </template>
</template>
