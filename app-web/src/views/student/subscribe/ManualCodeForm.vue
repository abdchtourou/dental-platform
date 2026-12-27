<script setup lang="ts">
/** For a QR that can't be read (frame 14): the server needs the serial and the backup code of the card. */
import { ref, watch } from 'vue'
import { cleanCode } from '@/lib/cardCode'
import { t } from '@/i18n'
import AppButton from '@/components/ui/AppButton.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import FormField from '@/components/ui/FormField.vue'
import TextInput from '@/components/ui/TextInput.vue'
import IconChevron from '@/assets/figma/chevron-select.svg?component'

defineProps<{ busy: boolean; disabled: boolean }>()
const emit = defineEmits<{ submit: [card: { serial: string; code: string }] }>()

const open = ref(false)
const serial = ref('')
const code = ref('')
const error = ref<string | null>(null)
watch([serial, code], () => (error.value = null))

function submit() {
  const card = { serial: cleanCode(serial.value), code: cleanCode(code.value) }
  error.value = card.serial && card.code ? null : t('subscribe.manual.required')
  if (!error.value) emit('submit', card)
}
defineExpose({ show: () => (open.value = true) })
</script>

<template>
  <div class="flex flex-col gap-3">
    <button
      type="button"
      class="focus-ring flex cursor-pointer items-center gap-1.5 self-start rounded-xs type-label-strong text-brand-text"
      :aria-expanded="open"
      @click="open = !open"
    >
      <FigmaIcon :icon="IconChevron" :class="['transition-transform', open ? '-rotate-90' : '']" />
      {{ $t('subscribe.manual.open') }}
    </button>
    <form v-if="open" class="flex flex-col gap-3" novalidate @submit.prevent="submit">
      <FormField v-slot="{ id, invalid }" :label="$t('subscribe.manual.serial')">
        <TextInput
          :id="id"
          v-model="serial"
          ltr
          :invalid="invalid || (!!error && !serial)"
          placeholder="DMS-002400"
          autocomplete="off"
          autocapitalize="characters"
          spellcheck="false"
        />
      </FormField>
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="$t('subscribe.manual.code')"
        :hint="$t('subscribe.manual.codeHint')"
        :error="error"
      >
        <TextInput
          :id="id"
          v-model="code"
          ltr
          :invalid="invalid"
          :aria-describedby="describedBy"
          placeholder="XXXX-XXXX-XXXX"
          autocomplete="off"
          autocapitalize="characters"
          spellcheck="false"
        />
      </FormField>
      <AppButton type="submit" size="sm" class="self-start" :loading="busy" :disabled="disabled">
        {{ $t(busy ? 'subscribe.checking' : 'subscribe.manual.submit') }}
      </AppButton>
    </form>
  </div>
</template>
