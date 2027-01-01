<script setup lang="ts">
/**
 * Illustration of a printed card (Figma frame 32, 215:12806): a 120 px box with the outside QR (it carries
 * only the serial, docs/card_qr_format.md) and a 120 px «scratch area» box captioned «QR التفعيل / تحت
 * طبقة الخدش». Given `activation` (only the page that opens an export file has it), that box shows the
 * activation QR itself, and both are captioned and set apart so a phone reads one at a time.
 */
import { onMounted, ref, watch } from 'vue'
import QRCode from 'qrcode'

const props = defineProps<{ serial: string; activation?: string }>()
const src = ref<string | null>(null)
const activationSrc = ref<string | null>(null)

/** The print colors (same in both themes: a card is printed on white). Read from the tokens. */
function token(name: string): string {
  return getComputedStyle(document.documentElement).getPropertyValue(name).trim()
}

async function qr(text: string): Promise<string | null> {
  try {
    return await QRCode.toDataURL(text, {
      margin: 0,
      width: 208,
      errorCorrectionLevel: 'M',
      color: {
        dark: token('--print-ink') || undefined,
        light: token('--print-paper') || undefined,
      },
    })
  } catch {
    return null
  }
}

async function render() {
  src.value = await qr(props.serial)
  activationSrc.value = props.activation ? await qr(props.activation) : null
}

onMounted(render)
watch(() => [props.serial, props.activation], render)
</script>

<template>
  <div
    :class="['flex flex-wrap gap-4', activation ? 'items-start justify-between' : 'items-center']"
  >
    <figure v-if="activation" class="flex flex-col items-center gap-2">
      <div class="grid size-30 place-items-center rounded-sm border border-soft bg-print-paper p-2">
        <img
          v-if="activationSrc"
          :src="activationSrc"
          :alt="$t('cardPreview.activationQrAlt', { serial })"
          class="size-[102px]"
          width="102"
          height="102"
        />
      </div>
      <figcaption class="type-meta text-secondary">{{ $t('cardPreview.activation') }}</figcaption>
    </figure>
    <figure class="flex flex-col items-center gap-2">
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
      <figcaption v-if="activation" class="type-meta text-secondary">
        {{ $t('cardPreview.outside') }}
      </figcaption>
    </figure>
    <div
      v-if="!activation"
      class="grid size-30 place-items-center rounded-sm p-2 text-center type-nav-group text-secondary-strong"
      aria-hidden="true"
    >
      <p>{{ $t('cardPreview.scratch1') }}<br />{{ $t('cardPreview.scratch2') }}</p>
    </div>
  </div>
</template>
