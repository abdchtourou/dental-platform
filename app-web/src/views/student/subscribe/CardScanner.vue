<script setup lang="ts">
/**
 * The camera with its frame (frames QR 07, QR 19). `start()` asks for the camera; the first QR it reads
 * stops it and is emitted. The reader is downloaded only when the camera is used.
 */
import { onBeforeUnmount, ref } from 'vue'
import type QrScanner from 'qr-scanner'
import { t } from '@/i18n'

defineProps<{ blocked: boolean }>()
const emit = defineEmits<{ scan: [text: string]; error: [message: string] }>()
const state = defineModel<'off' | 'starting' | 'on'>('state', { default: 'off' })

const video = ref<HTMLVideoElement | null>(null)
let scanner: QrScanner | null = null
let gone = false

function stop() {
  scanner?.destroy()
  scanner = null
  state.value = 'off'
}

async function start() {
  if (state.value !== 'off') return
  // Browsers hide the camera from pages that are not on https or localhost.
  if (!navigator.mediaDevices) return emit('error', t('scan.camera.insecure'))
  state.value = 'starting'
  try {
    const { default: Scanner } = await import('qr-scanner')
    if (gone || !video.value) return
    scanner = new Scanner(
      video.value,
      ({ data }) => {
        if (state.value !== 'on') return
        stop()
        emit('scan', data)
      },
      { preferredCamera: 'environment', maxScansPerSecond: 8, returnDetailedScanResult: true },
    )
    await scanner.start()
    // Left, or turned off by a typed code, while the camera was starting.
    if (gone || !scanner) return stop()
    state.value = 'on'
  } catch {
    stop()
    if (!gone) emit('error', t('scan.camera.failed'))
  }
}

onBeforeUnmount(() => {
  gone = true
  stop()
})
defineExpose({ start, stop })
</script>

<template>
  <div
    class="relative flex h-82.5 flex-col items-center justify-end overflow-hidden rounded-xl bg-deep p-3"
  >
    <video
      ref="video"
      playsinline
      muted
      :class="[
        'absolute inset-0 size-full object-cover transition-opacity',
        state === 'on' ? 'opacity-100' : 'opacity-0',
      ]"
      aria-hidden="true"
    />
    <span
      :class="[
        'absolute top-1/2 left-1/2 grid size-51 -translate-x-1/2 -translate-y-1/2 place-items-center rounded-xl border-3 border-on-dark-secondary',
        blocked ? 'opacity-40' : '',
      ]"
      aria-hidden="true"
    >
      <span v-if="!blocked" class="scan-line h-0.5 w-10/12 bg-on-dark-secondary" />
    </span>
    <p
      v-if="!blocked"
      class="relative rounded-xs bg-deep px-2 text-center type-supporting text-on-dark-secondary"
    >
      {{ $t('scan.aim') }}
    </p>
  </div>
</template>

<style scoped>
.scan-line {
  box-shadow: 0 0 12px var(--on-dark-secondary);
}
</style>
