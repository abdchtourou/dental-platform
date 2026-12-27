<script setup lang="ts">
/** Activating a card (frames 13–19): scan its QR, or type its codes, then choose the courses. */
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { activateCard } from '@/api/student'
import { isApiError } from '@/api/errors'
import { useSessionStore } from '@/stores/session'
import { useStudentStatus } from '@/composables/useStudentStatus'
import { parseCardQr } from '@/lib/cardCode'
import { errorMessage } from '@/lib/errorMessage'
import { t, te } from '@/i18n'
import ActionBar from '@/components/ui/ActionBar.vue'
import AppButton from '@/components/ui/AppButton.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import TopBar from '@/components/ui/TopBar.vue'
import VerificationNotice from '../home/VerificationNotice.vue'
import CardScanner from './CardScanner.vue'
import ManualCodeForm from './ManualCodeForm.vue'
import IconQr from '@/assets/figma/qr.svg?component'

const router = useRouter()
const queryClient = useQueryClient()
const session = useSessionStore()
const { verification, verified, credits } = useStudentStatus()

const scanner = ref<InstanceType<typeof CardScanner> | null>(null)
const manual = ref<InstanceType<typeof ManualCodeForm> | null>(null)
const camera = ref<'off' | 'starting' | 'on'>('off')
const error = ref<string | null>(null)

const activation = useMutation({
  mutationFn: activateCard,
  onSuccess: async (card) => {
    await queryClient.invalidateQueries({ queryKey: ['student', 'subscriptions'] })
    await router.replace({
      name: 'student-choose',
      state: { serial: card.serial, count: card.course_count },
    })
  },
  onError: (e, card) => {
    // The design words these for a scan; a typed code gets the server's own text for a wrong code.
    const key = isApiError(e) ? `subscribe.errors.${e.code}` : ''
    const typed = card.method === 'manual' && isApiError(e) && e.code === 'CODE_INVALID'
    error.value =
      te(key) && !typed
        ? t(key, { university: session.student?.university?.name ?? '' })
        : errorMessage(e)
  },
})
const busy = computed(() => activation.isPending.value)

function scan() {
  error.value = null
  void scanner.value?.start()
}
function read(text: string) {
  const card = parseCardQr(text)
  if (card) activation.mutate({ ...card, method: 'qr' })
  else error.value = t('subscribe.errors.CODE_INVALID')
}
function cameraFailed(message: string) {
  error.value = message
  manual.value?.show()
}
function typed(card: { serial: string; code: string }) {
  error.value = null
  scanner.value?.stop()
  activation.mutate({ ...card, method: 'manual' })
}
</script>

<template>
  <TopBar :title="$t('subscribe.title')" :back="{ name: 'student-home' }" />
  <div class="grid items-start gap-4 md:grid-cols-2 md:gap-6">
    <CardScanner ref="scanner" v-model:state="camera" @scan="read" @error="cameraFailed" />
    <div class="flex min-w-0 flex-col gap-4">
      <VerificationNotice v-if="verification.data.value" :status="verification.data.value" />
      <NoteBox v-if="credits.length">
        {{ $t('subscribe.waiting') }}
        <RouterLink :to="{ name: 'student-choose' }" class="focus-ring font-bold underline">
          {{ $t('subscribe.choose') }}
        </RouterLink>
      </NoteBox>
      <NoteBox>
        <i18n-t keypath="subscribe.info" scope="global" tag="span">
          <template #count>
            <strong class="font-bold">{{ $t('subscribe.infoCount') }}</strong>
          </template>
        </i18n-t>
      </NoteBox>
      <NoteBox v-if="error" tone="err" live>{{ error }}</NoteBox>
      <ManualCodeForm ref="manual" :busy="busy" :disabled="!verified" @submit="typed" />
    </div>
  </div>
  <ActionBar>
    <AppButton v-if="camera === 'on'" block variant="secondary" @click="scanner?.stop()">
      {{ $t('subscribe.stop') }}
    </AppButton>
    <AppButton
      v-else
      block
      :disabled="!verified"
      :loading="busy || camera === 'starting'"
      @click="scan"
    >
      <template #icon><FigmaIcon :icon="IconQr" /></template>
      {{
        $t(
          busy
            ? 'subscribe.checking'
            : camera === 'starting'
              ? 'subscribe.starting'
              : 'subscribe.scan',
        )
      }}
    </AppButton>
  </ActionBar>
</template>
