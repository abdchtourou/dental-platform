<script setup lang="ts">
/** For a QR that can't be read (frame QR 08): the code printed under the scratch layer is enough. */
import { computed, nextTick, ref, useId, watch } from 'vue'
import { cleanCode, isSerial } from '@/lib/cardCode'
import { t } from '@/i18n'
import AppButton from '@/components/ui/AppButton.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import TextInput from '@/components/ui/TextInput.vue'
import IconChevron from '@/assets/figma/chevron-select.svg?component'

/** `refusal`: what the server answered to the typed code. */
const props = defineProps<{ busy: boolean; disabled: boolean; refusal: string | null }>()
const emit = defineEmits<{ submit: [code: string]; edit: [] }>()

const id = useId()
const open = ref(false)
const code = ref('')
const mistake = ref<string | null>(null)
const error = computed(() => mistake.value ?? props.refusal)
watch(code, () => {
  mistake.value = null
  emit('edit')
})

function submit() {
  const typed = cleanCode(code.value)
  // The number printed beside the code is the usual mix-up; it would count as a failed try.
  mistake.value = !typed
    ? t('scan.manual.required')
    : isSerial(typed)
      ? t('scan.manual.serial')
      : null
  if (!mistake.value) emit('submit', typed)
}

const form = ref<HTMLFormElement | null>(null)
/** On a phone the form opens under the fixed button, so it is brought into view. */
async function show(focus = false) {
  open.value = true
  await nextTick()
  if (focus) form.value?.querySelector('input')?.focus({ preventScroll: true })
  form.value?.scrollIntoView({ block: 'center' })
}
watch(error, async (text) => {
  if (!text) return
  await nextTick()
  form.value?.scrollIntoView({ block: 'center' })
})
defineExpose({ show })
</script>

<template>
  <div class="flex flex-col gap-3">
    <button
      type="button"
      class="focus-ring flex min-h-10 cursor-pointer items-center gap-1.5 self-start rounded-xs type-label-strong text-brand-text"
      :aria-expanded="open"
      :aria-controls="id"
      @click="open ? (open = false) : show(true)"
    >
      <FigmaIcon :icon="IconChevron" :class="['transition-transform', open ? '-rotate-90' : '']" />
      {{ $t('scan.manual.open') }}
    </button>
    <form v-show="open" :id="id" ref="form" novalidate @submit.prevent="submit">
      <label :for="`${id}-code`" class="sr-only">{{ $t('scan.manual.code') }}</label>
      <div class="flex items-center gap-3">
        <TextInput
          :id="`${id}-code`"
          v-model="code"
          class="min-w-0 flex-1"
          :ltr="code !== ''"
          :invalid="!!error"
          :aria-describedby="error ? `${id}-error` : undefined"
          :placeholder="$t('scan.manual.placeholder')"
          maxlength="64"
          autocomplete="off"
          autocapitalize="characters"
          spellcheck="false"
        />
        <AppButton type="submit" size="sm" :loading="busy" :disabled="disabled">
          {{ $t('scan.manual.submit') }}
        </AppButton>
      </div>
      <p v-if="error" :id="`${id}-error`" class="mt-1.5 type-meta text-error" role="alert">
        {{ error }}
      </p>
    </form>
  </div>
</template>
