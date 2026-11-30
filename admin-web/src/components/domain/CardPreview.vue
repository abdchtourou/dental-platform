<script setup lang="ts">
/**
 * Illustration of a printed card (Figma frame 32, 215:12806): a 120 px box with the outside QR (it carries
 * only the serial, docs/card_qr_format.md) and a 120 px «scratch area» box captioned «QR التفعيل / تحت
 * طبقة الخدش». The QR is generated from the serial; no secret is ever shown.
 */
import { onMounted, ref, watch } from 'vue'
import QRCode from 'qrcode'

const props = defineProps<{ serial: string }>()
const src = ref<string | null>(null)

/** The print colors (same in both themes: a card is printed on white). Read from the tokens. */
function token(name: string): string {
  return getComputedStyle(document.documentElement).getPropertyValue(name).trim()
}

async function render() {
  try {
    src.value = await QRCode.toDataURL(props.serial, {
      margin: 0,
      width: 208,
      errorCorrectionLevel: 'M',
      color: {
        dark: token('--print-ink') || undefined,
        light: token('--print-paper') || undefined,
      },
    })
  } catch {
    src.value = null
  }
}

onMounted(render)
watch(() => props.serial, render)
</script>

<template>
  <div class="flex flex-wrap items-center gap-4">
    <div class="grid size-30 place-items-center rounded-sm border border-soft bg-print-paper p-2">
      <img
        v-if="src"
        :src="src"
        :alt="$t('cardPreview.qrAlt', { serial })"
        class="size-[102px]"
        width="102"
        height="102"
      />
    </div>
    <div
      class="grid size-30 place-items-center rounded-sm p-2 text-center type-nav-group text-secondary-strong"
      aria-hidden="true"
    >
      <p>{{ $t('cardPreview.scratch1') }}<br />{{ $t('cardPreview.scratch2') }}</p>
    </div>
  </div>
</template>
